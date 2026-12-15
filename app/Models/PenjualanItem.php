<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Baris barang/jasa dalam satu penjualan.
 *
 * @property int $id
 * @property int $penjualan_id
 * @property int $produk_id
 * @property string $nama
 * @property int $qty
 * @property int $harga
 * @property int $subtotal
 * @property int $hpp
 */
class PenjualanItem extends Model
{
    protected $table = 'penjualan_item';

    public $timestamps = false;

    protected $fillable = ['penjualan_id', 'produk_id', 'nama', 'qty', 'harga', 'subtotal', 'hpp'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['qty' => 'integer', 'harga' => 'integer', 'subtotal' => 'integer', 'hpp' => 'integer'];
    }

    /** @return BelongsTo<Penjualan, $this> */
    public function penjualan(): BelongsTo
    {
        return $this->belongsTo(Penjualan::class);
    }

    /** @return BelongsTo<Produk, $this> */
    public function produk(): BelongsTo
    {
        return $this->belongsTo(Produk::class);
    }
}
