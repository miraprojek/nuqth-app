<?php

namespace App\Integrations\Payment;

use App\Models\PaymentInvoice;
use App\Models\Santri;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * Midtrans (sandbox/production). VA & QRIS lewat Core API `/v2/charge`, tautan lewat Snap.
 * Webhook: signature_key = SHA512(order_id + status_code + gross_amount + server_key).
 */
final class MidtransDriver implements GatewayPembayaran
{
    public function nama(): string
    {
        return 'midtrans';
    }

    public function siap(): bool
    {
        return $this->kunci() !== '';
    }

    public function buatInvoice(PaymentInvoice $invoice, Santri $santri): HasilInvoice
    {
        $jam = max(1, (int) pengaturan('keuangan.gateway_kedaluwarsa_jam', 24));
        $dasar = ['order_id' => $invoice->nomor, 'gross_amount' => $invoice->jumlah];
        $pelanggan = ['first_name' => mb_substr($santri->nama, 0, 50)];
        $kedaluwarsa = ['unit' => 'hour', 'duration' => $jam];

        try {
            if ($invoice->metode === 'tautan') {
                $res = Http::withBasicAuth($this->kunci(), '')->acceptJson()->timeout(20)
                    ->post($this->snapUrl().'/snap/v1/transactions', [
                        'transaction_details' => $dasar, 'customer_details' => $pelanggan, 'expiry' => $kedaluwarsa,
                    ]);
                $this->pastikan($res->successful(), $res->json('error_messages.0') ?? $res->body());

                return new HasilInvoice((string) $res->json('token'), url: (string) $res->json('redirect_url'), kedaluwarsa: Carbon::now()->addHours($jam));
            }

            $body = $invoice->metode === 'qris'
                ? ['payment_type' => 'qris', 'qris' => ['acquirer' => 'gopay']]
                : ['payment_type' => 'bank_transfer', 'bank_transfer' => ['bank' => $invoice->bank ?: 'bni']];
            $res = Http::withBasicAuth($this->kunci(), '')->acceptJson()->timeout(20)
                ->post($this->apiUrl().'/v2/charge', $body + ['transaction_details' => $dasar, 'customer_details' => $pelanggan, 'custom_expiry' => ['expiry_duration' => $jam, 'unit' => 'hour']]);
            $this->pastikan($res->successful() && in_array((string) $res->json('status_code'), ['200', '201'], true), $res->json('status_message') ?? $res->body());

            return new HasilInvoice(
                (string) $res->json('transaction_id'),
                url: $res->json('actions.0.url'),
                vaNumber: $res->json('va_numbers.0.va_number') ?? $res->json('permata_va_number'),
                qrString: $res->json('qr_string'),
                kedaluwarsa: Carbon::now()->addHours($jam),
            );
        } catch (ConnectionException $e) {
            throw new GagalGateway('Midtrans tidak dapat dihubungi: '.$e->getMessage(), previous: $e);
        }
    }

    public function verifikasi(Request $request): bool
    {
        $orderId = (string) $request->input('order_id', '');
        $sig = (string) $request->input('signature_key', '');

        if ($orderId === '' || $sig === '' || ! $this->siap()) {
            return false;
        }

        $harapan = hash('sha512', $orderId.$request->input('status_code').$request->input('gross_amount').$this->kunci());

        return hash_equals($harapan, $sig);
    }

    /** @param  array<string, mixed>  $payload */
    public function uraikan(array $payload): NotifikasiGateway
    {
        $trx = (string) ($payload['transaction_id'] ?? '');
        $statusAsli = (string) ($payload['transaction_status'] ?? '');

        if ($trx === '' || $statusAsli === '' || empty($payload['order_id'])) {
            throw new GagalGateway('Payload Midtrans tidak dikenali.');
        }

        $fraud = (string) ($payload['fraud_status'] ?? 'accept');
        $status = match (true) {
            $statusAsli === 'settlement', $statusAsli === 'capture' && $fraud === 'accept' => NotifikasiGateway::LUNAS,
            $statusAsli === 'pending' => NotifikasiGateway::MENUNGGU,
            $statusAsli === 'expire' => NotifikasiGateway::KEDALUWARSA,
            default => NotifikasiGateway::GAGAL,
        };

        return new NotifikasiGateway("{$trx}:{$statusAsli}", (string) $payload['order_id'], $status, $statusAsli,
            (int) round((float) ($payload['gross_amount'] ?? 0)), $trx);
    }

    private function kunci(): string
    {
        return (string) config('services.midtrans.server_key', '');
    }

    private function apiUrl(): string
    {
        return config('services.midtrans.production') ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com';
    }

    private function snapUrl(): string
    {
        return config('services.midtrans.production') ? 'https://app.midtrans.com' : 'https://app.sandbox.midtrans.com';
    }

    private function pastikan(bool $ok, mixed $pesan): void
    {
        if (! $ok) {
            throw new GagalGateway('Midtrans menolak: '.mb_substr(is_string($pesan) ? $pesan : (string) json_encode($pesan), 0, 200));
        }
    }
}
