<?php

namespace App\Integrations\Payment;

use App\Enums\StatusDokumen;
use App\Models\PaymentInvoice;
use App\Models\Santri;
use Illuminate\Support\Facades\Log;

/**
 * Meneruskan invoice berstatus `baru` ke gateway (dipanggil setelah commit, D-083). Kegagalan dicatat di invoice
 * (status gagal + pesan) — tidak ada jurnal yang tersentuh.
 */
final class PengirimInvoice
{
    public function __construct(private readonly PaymentGateways $gateways) {}

    public function kirim(int $invoiceId): PaymentInvoice
    {
        $invoice = PaymentInvoice::query()->withoutGlobalScopes()->findOrFail($invoiceId);

        if ($invoice->status !== StatusDokumen::Baru) {
            return $invoice;
        }

        $santri = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail($invoice->santri_id);

        try {
            $hasil = $this->gateways->driver($invoice->gateway)->buatInvoice($invoice, $santri);
            $invoice->forceFill([
                'status' => StatusDokumen::Menunggu, 'ref_gateway' => $hasil->ref, 'url' => $hasil->url, 'va_number' => $hasil->vaNumber,
                'qr_string' => $hasil->qrString, 'kedaluwarsa_pada' => $hasil->kedaluwarsa, 'galat' => null,
            ])->save();
        } catch (GagalGateway $e) {
            Log::warning('Invoice gateway gagal', ['invoice' => $invoice->nomor, 'galat' => $e->getMessage()]);
            $invoice->forceFill(['status' => StatusDokumen::Gagal, 'galat' => mb_substr($e->getMessage(), 0, 255)])->save();
        }

        return $invoice;
    }
}
