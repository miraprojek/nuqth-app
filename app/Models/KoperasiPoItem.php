<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Baris pesanan barang.
 *
 * @property int $id
 * @property int $koperasi_po_id
 * @property int $produk_id
 * @property string $nama
 * @property int $qty_pesan
 * @property int $qty_terima
 * @property int $harga
 * @property-read Produk $produk
 */
class KoperasiPoItem extends Model
{
    public $timestamps = false;

    protected $table = 'koperasi_po_item';

    protected $fillable = ['koperasi_po_id', 'produk_id', 'nama', 'qty_pesan', 'qty_terima', 'harga'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['qty_pesan' => 'integer', 'qty_terima' => 'integer', 'harga' => 'integer'];
    }

    /** @return BelongsTo<Produk, $this> */
    public function produk(): BelongsTo
    {
        return $this->belongsTo(Produk::class)->withoutGlobalScopes(['unit']);
    }
}
