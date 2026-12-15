<?php

namespace App\Models;

use App\Enums\StatusDokumen;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Tagihan pembayaran daring (VA/QRIS/tautan) ke gateway Midtrans/Xendit (SPEC §9 butir 7, D-083).
 *
 * @property int $id
 * @property string $nomor
 * @property int $unit_id
 * @property int $santri_id
 * @property string $gateway
 * @property string $metode
 * @property string|null $bank
 * @property int $jumlah
 * @property array<mixed>|null $tagihan_ids
 * @property StatusDokumen $status
 * @property string|null $ref_gateway
 * @property string|null $url
 * @property string|null $va_number
 * @property string|null $qr_string
 * @property string|null $galat
 * @property Carbon|null $kedaluwarsa_pada
 * @property Carbon|null $dibayar_pada
 * @property int|null $pembayaran_id
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PaymentInvoice extends Model
{
    use HasPembuat, TerikatUnit;

    protected $table = 'payment_invoices';

    protected $fillable = ['nomor', 'unit_id', 'santri_id', 'gateway', 'metode', 'bank', 'jumlah', 'tagihan_ids', 'status', 'ref_gateway', 'url', 'va_number', 'qr_string', 'galat', 'kedaluwarsa_pada', 'dibayar_pada', 'pembayaran_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['jumlah' => 'integer', 'tagihan_ids' => 'array', 'status' => StatusDokumen::class, 'kedaluwarsa_pada' => 'datetime', 'dibayar_pada' => 'datetime'];
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes(['unit', 'kelas']);
    }

    /** @return BelongsTo<Pembayaran, $this> */
    public function pembayaran(): BelongsTo
    {
        return $this->belongsTo(Pembayaran::class);
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
