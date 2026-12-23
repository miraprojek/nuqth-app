<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Hitungan satu produk dalam sesi opname. `stok_buku` difoto saat dihitung.
 *
 * @property int $id
 * @property int $koperasi_opname_id
 * @property int $produk_id
 * @property int $stok_buku
 * @property int $stok_fisik
 * @property bool $hitung_ulang
 * @property int|null $nilai
 * @property string|null $catatan
 * @property int|null $dihitung_oleh
 * @property Carbon $dihitung_at
 * @property-read Produk $produk
 * @property-read User|null $penghitung
 */
class KoperasiOpnameItem extends Model
{
    public $timestamps = false;

    protected $table = 'koperasi_opname_item';

    protected $fillable = ['koperasi_opname_id', 'produk_id', 'stok_buku', 'stok_fisik', 'hitung_ulang', 'nilai', 'catatan', 'dihitung_oleh', 'dihitung_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['stok_buku' => 'integer', 'stok_fisik' => 'integer', 'hitung_ulang' => 'boolean', 'nilai' => 'integer', 'dihitung_at' => 'datetime'];
    }

    /** @return BelongsTo<Produk, $this> */
    public function produk(): BelongsTo
    {
        return $this->belongsTo(Produk::class)->withoutGlobalScopes(['unit']);
    }

    /** @return BelongsTo<User, $this> */
    public function penghitung(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dihitung_oleh');
    }
}
