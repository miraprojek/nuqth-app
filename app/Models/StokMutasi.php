<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Mutasi stok produk (pembelian, penjualan, opname, batal).
 *
 * @property int $id
 * @property int $produk_id
 * @property Carbon $tanggal
 * @property string $jenis
 * @property int $qty
 * @property int $harga_pokok
 * @property int $nilai
 * @property string|null $referensi_type
 * @property int|null $referensi_id
 * @property string|null $keterangan
 * @property int|null $jurnal_id
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class StokMutasi extends Model
{
    use HasPembuat;

    protected $table = 'stok_mutasi';

    protected $fillable = ['produk_id', 'tanggal', 'jenis', 'qty', 'harga_pokok', 'nilai', 'referensi_type', 'referensi_id', 'keterangan', 'jurnal_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['tanggal' => 'date', 'qty' => 'integer', 'harga_pokok' => 'integer', 'nilai' => 'integer'];
    }

    /** @return BelongsTo<Produk, $this> */
    public function produk(): BelongsTo
    {
        return $this->belongsTo(Produk::class);
    }
}
