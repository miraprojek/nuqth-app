<?php

namespace App\Integrations\Payment;

use App\Models\PaymentInvoice;
use App\Models\Santri;
use Illuminate\Http\Request;

/**
 * Kontrak driver payment gateway (D-083). Kredensial hanya dari config/services.php (.env), tidak pernah dari
 * tabel settings dan tidak pernah dikembalikan ke API/MCP.
 */
interface GatewayPembayaran
{
    public function nama(): string;

    /** Driver terkonfigurasi (kunci tersedia). */
    public function siap(): bool;

    /** Buat VA / QRIS / tautan bayar di gateway. Melempar GagalGateway bila ditolak. */
    public function buatInvoice(PaymentInvoice $invoice, Santri $santri): HasilInvoice;

    /** Verifikasi keaslian webhook (signature / token callback). */
    public function verifikasi(Request $request): bool;

    /**
     * Uraikan payload webhook menjadi bentuk netral. Melempar GagalGateway bila payload tidak dikenali.
     *
     * @param  array<string, mixed>  $payload
     */
    public function uraikan(array $payload): NotifikasiGateway;
}
