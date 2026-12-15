<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Webhook mentah dari gateway pembayaran: disimpan apa adanya, signature diverifikasi, diproses idempoten (SPEC §7.6).
 *
 * @property int $id
 * @property string $gateway
 * @property string $event_id
 * @property string|null $order_id
 * @property string|null $status_gateway
 * @property int|null $jumlah
 * @property array<mixed> $payload
 * @property bool $signature_valid
 * @property string|null $hasil
 * @property string|null $galat
 * @property int|null $payment_invoice_id
 * @property int|null $pembayaran_id
 * @property Carbon|null $diproses_pada
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PaymentGatewayEvent extends Model
{
    protected $table = 'payment_gateway_events';

    protected $fillable = ['gateway', 'event_id', 'order_id', 'status_gateway', 'jumlah', 'payload', 'signature_valid', 'hasil', 'galat', 'payment_invoice_id', 'pembayaran_id', 'diproses_pada'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['payload' => 'array', 'signature_valid' => 'boolean', 'jumlah' => 'integer', 'diproses_pada' => 'datetime'];
    }

    /** @return BelongsTo<PaymentInvoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(PaymentInvoice::class, 'payment_invoice_id');
    }

    /** @return BelongsTo<Pembayaran, $this> */
    public function pembayaran(): BelongsTo
    {
        return $this->belongsTo(Pembayaran::class);
    }
}
