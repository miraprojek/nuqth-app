<?php

namespace App\Actions\Keuangan;

use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusDokumen;
use App\Enums\StatusTagihan;
use App\Integrations\Payment\PaymentGateways;
use App\Integrations\Payment\PengirimInvoice;
use App\Models\PaymentInvoice;
use App\Models\Santri;
use App\Models\Tagihan;
use App\Support\Keuangan\Penomoran;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Buat tagihan pembayaran daring (VA/QRIS/tautan) untuk sisa tagihan santri lewat gateway aktif (SPEC §9 butir 7,
 * D-083). Belum ada uang bergerak — jurnal baru terbentuk saat webhook lunas. Permintaan ke gateway dikirim setelah
 * commit (dry_run aman). R1.
 *
 * Input: santri_id, metode (va|qris|tautan), bank? (bni|bri|mandiri|permata|bca), jumlah? (bawaan = sisa tagihan terbuka), tagihan_ids?
 */
final class BuatInvoiceGateway extends Action
{
    use CakupanUnit;

    public function __construct(private readonly PaymentGateways $gateways) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Buat tagihan pembayaran daring';
    }

    public function permission(): string
    {
        return 'pembayaran.terima';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Santri::class, self::id($input, 'santri_id'));
    }

    public function rules(array $input): array
    {
        return [
            'santri_id' => ['required', 'integer', 'exists:santri,id'],
            'metode' => ['required', Rule::in(['va', 'qris', 'tautan'])],
            'bank' => ['nullable', Rule::in(['bni', 'bri', 'mandiri', 'permata', 'bca', 'bsi'])],
            'jumlah' => ['nullable', 'integer', 'min:10000'],
            'tagihan_ids' => ['nullable', 'array'],
            'tagihan_ids.*' => ['integer'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $gateway = $this->gateways->aktif();

        if ($gateway === null) {
            return ActionResult::rejected('Payment gateway belum diaktifkan di Pengaturan → Keuangan.');
        }

        if (! $this->gateways->driver($gateway)->siap()) {
            return ActionResult::rejected('Kunci API '.ucfirst($gateway).' belum diisi di berkas .env server.');
        }

        $santri = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['santri_id']);
        $q = Tagihan::query()->withoutGlobalScopes(['unit'])->where('santri_id', $santri->id)
            ->whereIn('status', [StatusTagihan::Belum, StatusTagihan::Sebagian]);

        if (! empty($input['tagihan_ids'])) {
            $q->whereIn('id', array_map('intval', (array) $input['tagihan_ids']));
        }

        $terbuka = $q->get();
        $sisa = (int) $terbuka->sum(fn (Tagihan $t): int => $t->sisa());
        $jumlah = isset($input['jumlah']) ? (int) $input['jumlah'] : $sisa;

        if ($jumlah < 10000) {
            return ActionResult::rejected('Tidak ada sisa tagihan yang dapat dibayar daring (minimal Rp10.000).');
        }

        $invoice = PaymentInvoice::query()->create([
            'nomor' => Penomoran::berikut('payment_invoices', 'PG-'.now()->format('Ym').'-', 5),
            'unit_id' => $santri->unit_id, 'santri_id' => $santri->id, 'gateway' => $gateway, 'metode' => (string) $input['metode'],
            'bank' => $input['metode'] === 'va' ? ($input['bank'] ?? 'bni') : null, 'jumlah' => $jumlah,
            'tagihan_ids' => $terbuka->pluck('id')->all(), 'status' => StatusDokumen::Baru,
        ]);

        $id = $invoice->id;
        DB::afterCommit(fn () => app(PengirimInvoice::class)->kirim($id));

        return ActionResult::ok(
            data: ['id' => $invoice->id, 'nomor' => $invoice->nomor, 'gateway' => $gateway, 'jumlah' => $jumlah],
            subject: $invoice,
            before: [],
            after: ['nomor' => $invoice->nomor, 'gateway' => $gateway, 'metode' => $invoice->metode, 'jumlah' => $jumlah],
            message: "Tagihan daring {$invoice->nomor} ".Rupiah::format($jumlah).' dibuat; kode bayar diminta ke '.ucfirst($gateway).'.',
        );
    }
}
