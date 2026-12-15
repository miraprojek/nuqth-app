<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Outlet koperasi: tipe barang (berstok) atau jasa (laundry, tanpa stok).
 *
 * @property int $id
 * @property string $kode
 * @property string $nama
 * @property string $tipe
 * @property int|null $unit_id
 * @property int $akun_kas_id
 * @property bool $is_aktif
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Outlet extends Model
{
    use HasPembuat, TerikatUnit;

    protected $table = 'outlet';

    protected $fillable = ['kode', 'nama', 'tipe', 'unit_id', 'akun_kas_id', 'is_aktif'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_aktif' => 'boolean'];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return BelongsTo<Akun, $this> */
    public function akunKas(): BelongsTo
    {
        return $this->belongsTo(Akun::class, 'akun_kas_id')->withTrashed();
    }

    /** @return HasMany<Produk, $this> */
    public function produk(): HasMany
    {
        return $this->hasMany(Produk::class, 'outlet_id');
    }
}
