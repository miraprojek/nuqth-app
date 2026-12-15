<?php

namespace App\Actions\Keuangan;

use App\Accounting\PencatatPembayaran;
use App\Accounting\PetaAkun;
use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\MetodeBayar;
use App\Enums\StatusDokumen;
use App\Integrations\Payment\NotifikasiGateway;
use App\Integrations\Payment\PaymentGateways;
use App\Jobs\KwitansiDaringJob;
use App\Models\PaymentGatewayEvent;
use App\Models\PaymentInvoice;
use App\Models\Santri;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Proses satu webhook gateway yang signature-nya valid (SPEC §7.6, D-083). Idempoten: event yang sudah punya hasil
 * diabaikan, invoice yang sudah dibayar tidak dicatat ulang. Lunas → PencatatPembayaran metode gateway ke akun
 * penampung (alokasi FIFO, kelebihan → titipan), lalu kwitansi PDF & notifikasi lewat antrean. R2.
 *
 * Input: event_id (payment_gateway_events.id)
 */
final class ProsesWebhookPembayaran extends Action
{
    public function __construct(
        private readonly PaymentGateways $gateways,
        private readonly PencatatPembayaran $kasir,
    ) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Proses notifikasi pembayaran daring';
    }

    public function permission(): string
    {
        return 'pembayaran.terima';
    }

    public function rules(array $input): array
    {
        return ['event_id' => ['required', 'integer', 'exists:payment_gateway_events,id']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $event = PaymentGatewayEvent::query()->lockForUpdate()->findOrFail((int) $input['event_id']);

        if ($event->hasil !== null) {
            return ActionResult::ok(data: ['hasil' => 'duplikat'], subject: $event, before: [], after: [], message: 'Notifikasi sudah pernah diproses.');
        }

        if (! $event->signature_valid) {
            return $this->tutup($event, 'ditolak_signature', 'Signature tidak valid.');
        }

        $n = $this->gateways->driver($event->gateway)->uraikan((array) $event->payload);
        $invoice = PaymentInvoice::query()->withoutGlobalScopes()->where('nomor', $n->orderId)->where('gateway', $event->gateway)->lockForUpdate()->first();

        if ($invoice === null) {
            return $this->tutup($event, 'galat', "Invoice {$n->orderId} tidak ditemukan.");
        }

        $event->forceFill(['payment_invoice_id' => $invoice->id])->save();

        if ($n->status !== NotifikasiGateway::LUNAS) {
            if ($invoice->status !== StatusDokumen::Dibayar) {
                $invoice->forceFill(['status' => match ($n->status) {
                    NotifikasiGateway::KEDALUWARSA => StatusDokumen::Kedaluwarsa,
                    NotifikasiGateway::GAGAL => StatusDokumen::Gagal,
                    default => StatusDokumen::Menunggu,
                }])->save();
            }

            return $this->tutup($event, 'diproses', "Status {$n->statusAsli} dicatat.");
        }

        if ($invoice->status === StatusDokumen::Dibayar || $invoice->pembayaran_id !== null) {
            return $this->tutup($event, 'diabaikan', "Invoice {$invoice->nomor} sudah lunas sebelumnya.");
        }

        if ($n->jumlah <= 0) {
            return $this->tutup($event, 'galat', 'Nominal pembayaran tidak valid.');
        }

        $santri = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail($invoice->santri_id);
        Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->whereKey($santri->id)->lockForUpdate()->first();

        try {
            $pembayaran = DB::transaction(fn () => $this->kasir->catat(
                $santri, Carbon::today()->toDateString(), MetodeBayar::Gateway, PetaAkun::muat()->id(PetaAkun::KAS_GATEWAY), $n->jumlah, 0,
                ucfirst($event->gateway), "Pembayaran daring {$invoice->nomor} ({$n->statusAsli})", null, true,
                ['ref_gateway' => $n->ref, 'payment_invoice_id' => $invoice->id],
            ));
        } catch (ValidationException $e) {
            return $this->tutup($event, 'galat', mb_substr(collect($e->errors())->flatten()->first() ?? $e->getMessage(), 0, 250));
        }

        $invoice->forceFill(['status' => StatusDokumen::Dibayar, 'dibayar_pada' => now(), 'pembayaran_id' => $pembayaran->id])->save();
        $event->forceFill(['pembayaran_id' => $pembayaran->id])->save();
        $this->tutup($event, 'diproses', null);

        $pid = $pembayaran->id;
        DB::afterCommit(fn () => KwitansiDaringJob::dispatch($pid));

        return ActionResult::ok(
            data: ['hasil' => 'diproses', 'pembayaran_id' => $pembayaran->id, 'nomor' => $pembayaran->nomor],
            subject: $pembayaran,
            before: ['invoice' => $invoice->nomor, 'status' => 'menunggu'],
            after: ['invoice' => $invoice->nomor, 'status' => 'dibayar', 'pembayaran' => $pembayaran->nomor, 'jumlah' => $n->jumlah, 'titipan' => $pembayaran->titipan],
            message: "Pembayaran daring {$invoice->nomor} ".Rupiah::format($n->jumlah)." tercatat ({$pembayaran->nomor}).",
        );
    }

    private function tutup(PaymentGatewayEvent $event, string $hasil, ?string $pesan): ActionResult
    {
        $event->forceFill(['hasil' => $hasil, 'galat' => $hasil === 'diproses' || $hasil === 'diabaikan' ? null : $pesan, 'diproses_pada' => now()])->save();

        return ActionResult::ok(data: ['hasil' => $hasil], subject: $event, before: [], after: ['hasil' => $hasil], message: $pesan ?? 'Notifikasi diproses.');
    }
}
