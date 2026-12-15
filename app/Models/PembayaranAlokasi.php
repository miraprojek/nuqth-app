<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Porsi pembayaran untuk satu tagihan.
 *
 * @property int $id
 * @property int $pembayaran_id
 * @property int $tagihan_id
 * @property int $jumlah
 * @property-read Tagihan $tagihan
 * @property-read Pembayaran $pembayaran
 */
class PembayaranAlokasi extends Model
{
    public $timestamps = false;

    protected $table = 'pembayaran_alokasi';

    protected $fillable = ['pembayaran_id', 'tagihan_id', 'jumlah'];

    protected function casts(): array
    {
        return ['jumlah' => 'integer'];
    }

    /** @return BelongsTo<Tagihan, $this> */
    public function tagihan(): BelongsTo
    {
        return $this->belongsTo(Tagihan::class)->withoutGlobalScopes()->withTrashed();
    }

    /** @return BelongsTo<Pembayaran, $this> */
    public function pembayaran(): BelongsTo
    {
        return $this->belongsTo(Pembayaran::class)->withoutGlobalScopes();
    }
}
