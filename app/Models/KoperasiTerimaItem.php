<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Baris penerimaan barang.
 *
 * @property int $id
 * @property int $koperasi_terima_id
 * @property int $koperasi_po_item_id
 * @property int $produk_id
 * @property int $qty
 * @property int $harga
 * @property int $nilai
 * @property-read Produk $produk
 */
class KoperasiTerimaItem extends Model
{
    public $timestamps = false;

    protected $table = 'koperasi_terima_item';

    protected $fillable = ['koperasi_terima_id', 'koperasi_po_item_id', 'produk_id', 'qty', 'harga', 'nilai'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['qty' => 'integer', 'harga' => 'integer', 'nilai' => 'integer'];
    }

    /** @return BelongsTo<Produk, $this> */
    public function produk(): BelongsTo
    {
        return $this->belongsTo(Produk::class)->withoutGlobalScopes(['unit']);
    }
}
