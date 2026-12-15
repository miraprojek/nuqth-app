<?php

namespace App\Integrations\Payment;

use App\Models\PaymentInvoice;
use App\Models\Santri;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * Xendit Invoice API (`POST /v2/invoices`, mode test memakai secret key `xnd_development_…`). VA/QRIS dibatasi
 * lewat `payment_methods`. Webhook diverifikasi dengan header `x-callback-token`.
 */
final class XenditDriver implements GatewayPembayaran
{
    public function nama(): string
    {
        return 'xendit';
    }

    public function siap(): bool
    {
        return (string) config('services.xendit.secret_key', '') !== '';
    }

    public function buatInvoice(PaymentInvoice $invoice, Santri $santri): HasilInvoice
    {
        $jam = max(1, (int) pengaturan('keuangan.gateway_kedaluwarsa_jam', 24));
        $metode = match ($invoice->metode) {
            'qris' => ['QRIS'],
            'va' => [strtoupper($invoice->bank ?: 'BNI')],
            default => null,
        };

        try {
            $res = Http::withBasicAuth((string) config('services.xendit.secret_key'), '')->acceptJson()->timeout(20)
                ->post('https://api.xendit.co/v2/invoices', array_filter([
                    'external_id' => $invoice->nomor,
                    'amount' => $invoice->jumlah,
                    'description' => 'Pembayaran tagihan '.mb_substr($santri->nama, 0, 60),
                    'invoice_duration' => $jam * 3600,
                    'currency' => 'IDR',
                    'payment_methods' => $metode,
                ], fn ($v) => $v !== null));
        } catch (ConnectionException $e) {
            throw new GagalGateway('Xendit tidak dapat dihubungi: '.$e->getMessage(), previous: $e);
        }

        if (! $res->successful()) {
            throw new GagalGateway('Xendit menolak: '.mb_substr((string) ($res->json('message') ?? $res->body()), 0, 200));
        }

        return new HasilInvoice((string) $res->json('id'), url: $res->json('invoice_url'),
            kedaluwarsa: $res->json('expiry_date') ? Carbon::parse((string) $res->json('expiry_date')) : Carbon::now()->addHours($jam));
    }

    public function verifikasi(Request $request): bool
    {
        $token = (string) config('services.xendit.callback_token', '');

        return $token !== '' && hash_equals($token, (string) $request->header('x-callback-token', ''));
    }

    /** @param  array<string, mixed>  $payload */
    public function uraikan(array $payload): NotifikasiGateway
    {
        $id = (string) ($payload['id'] ?? '');
        $statusAsli = strtoupper((string) ($payload['status'] ?? ''));

        if ($id === '' || $statusAsli === '' || empty($payload['external_id'])) {
            throw new GagalGateway('Payload Xendit tidak dikenali.');
        }

        $status = match ($statusAsli) {
            'PAID', 'SETTLED' => NotifikasiGateway::LUNAS,
            'PENDING' => NotifikasiGateway::MENUNGGU,
            'EXPIRED' => NotifikasiGateway::KEDALUWARSA,
            default => NotifikasiGateway::GAGAL,
        };

        return new NotifikasiGateway("{$id}:{$statusAsli}", (string) $payload['external_id'], $status, $statusAsli,
            (int) ($payload['paid_amount'] ?? $payload['amount'] ?? 0), $id);
    }
}
