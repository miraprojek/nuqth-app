<?php

namespace App\Models;

use App\Enums\KategoriSurveiMutu;
use App\Enums\StatusLayanan;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Survei bertarget peran (builder pertanyaan).
 *
 * @property int $id
 * @property int|null $unit_id
 * @property string $judul
 * @property string|null $deskripsi
 * @property array<string, mixed> $target
 * @property bool $anonim
 * @property KategoriSurveiMutu|null $kategori_mutu
 * @property Carbon|null $mulai
 * @property Carbon|null $selesai
 * @property StatusLayanan $status
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Survei extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'survei';

    protected $fillable = ['unit_id', 'judul', 'deskripsi', 'target', 'anonim', 'kategori_mutu', 'mulai', 'selesai', 'status'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['target' => 'array', 'anonim' => 'boolean', 'kategori_mutu' => KategoriSurveiMutu::class, 'mulai' => 'date', 'selesai' => 'date', 'status' => StatusLayanan::class];
    }

    /** @return HasMany<SurveiPertanyaan, $this> */
    public function pertanyaan(): HasMany
    {
        return $this->hasMany(SurveiPertanyaan::class, 'survei_id');
    }

    /** @return HasMany<SurveiRespon, $this> */
    public function respon(): HasMany
    {
        return $this->hasMany(SurveiRespon::class, 'survei_id');
    }
}
