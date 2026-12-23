<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Norma lokal Tes Penalaran: skor mentah ke persentil per kelompok (mis. TMI-1). Bukan konversi ke IQ (§B2 butir 1).
 *
 * @property int $id
 * @property int $unit_id
 * @property int $instrumen_id
 * @property string $kelompok
 * @property int $skor_mentah
 * @property float $persentil
 * @property int $n_sampel
 * @property Carbon $dibuat_at
 */
class PotensiNorma extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'potensi_norma';

    protected $fillable = ['unit_id', 'instrumen_id', 'kelompok', 'skor_mentah', 'persentil', 'n_sampel', 'dibuat_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['unit_id' => 'integer', 'instrumen_id' => 'integer', 'skor_mentah' => 'integer', 'persentil' => 'float', 'n_sampel' => 'integer', 'dibuat_at' => 'datetime'];
    }
}
