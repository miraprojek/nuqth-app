<?php

namespace App\Models;

use App\Enums\JenisKelamin;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Gedung asrama (SPEC §6.7 Asrama). unit_id null = asrama bersama semua unit.
 *
 * @property int $id
 * @property int|null $unit_id
 * @property string $nama
 * @property JenisKelamin|null $jk
 * @property string|null $keterangan
 * @property bool $is_aktif
 */
class AsramaGedung extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'asrama_gedung';

    public const KOLOM = ['unit_id', 'nama', 'jk', 'keterangan', 'is_aktif'];

    protected $fillable = self::KOLOM;

    protected function casts(): array
    {
        return ['jk' => JenisKelamin::class, 'is_aktif' => 'boolean'];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    /** @return HasMany<Kamar, $this> */
    public function kamar(): HasMany
    {
        return $this->hasMany(Kamar::class);
    }
}
