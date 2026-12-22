<?php

namespace App\Models;

use App\Enums\TipeRombel;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Bidang studi TMI & kelompok mapel Kurikulum Merdeka (Tahap 12B). Berlaku lintas unit.
 *
 * @property int $id
 * @property string $kode
 * @property string $nama
 * @property string|null $nama_arab
 * @property string|null $nama_inggris
 * @property TipeRombel $jalur
 * @property string|null $fase
 * @property int|null $sks_biasa
 * @property int|null $sks_intensif
 * @property int $urutan
 */
class BidangStudi extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'bidang_studi';

    public const KOLOM = ['kode', 'nama', 'nama_arab', 'jalur', 'fase', 'sks_biasa', 'sks_intensif', 'urutan'];

    protected $fillable = [...self::KOLOM, 'nama_inggris'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['jalur' => TipeRombel::class, 'sks_biasa' => 'integer', 'sks_intensif' => 'integer', 'urutan' => 'integer'];
    }

    /** @return HasMany<Mapel, $this> */
    public function mapel(): HasMany
    {
        return $this->hasMany(Mapel::class);
    }
}
