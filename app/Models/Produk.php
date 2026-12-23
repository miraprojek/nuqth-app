<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatOutlet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Barang/jasa yang dijual outlet koperasi; stok & harga pokok rata-rata untuk outlet barang.
 *
 * @property int $id
 * @property int $outlet_id
 * @property string $kode
 * @property string|null $barcode
 * @property string $nama
 * @property string $satuan
 * @property int $harga_jual
 * @property int $harga_pokok
 * @property int $stok
 * @property int $stok_minimum
 * @property int $nilai_stok
 * @property bool $is_aktif
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Produk extends Model
{
    use HasPembuat, TerikatOutlet;

    protected $table = 'produk';

    protected $fillable = ['outlet_id', 'kode', 'barcode', 'nama', 'satuan', 'harga_jual', 'stok_minimum', 'is_aktif'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['harga_jual' => 'integer', 'harga_pokok' => 'integer', 'stok' => 'integer', 'stok_minimum' => 'integer', 'nilai_stok' => 'integer', 'is_aktif' => 'boolean'];
    }

    /** @return BelongsTo<Outlet, $this> */
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }
}
