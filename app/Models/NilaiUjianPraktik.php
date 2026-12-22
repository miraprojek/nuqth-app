<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Nilai Ujian Praktik per santri × komponen × tahun ajaran (D-187). `nilai` null = belum diuji.
 *
 * @property int $id
 * @property int $santri_id
 * @property int $unit_id
 * @property int $komponen_id
 * @property int $tahun_ajaran_id
 * @property string|null $nilai
 * @property string|null $catatan
 * @property string $sumber
 * @property int|null $ujian_event_id
 */
class NilaiUjianPraktik extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'nilai_ujian_praktik';

    protected $fillable = ['santri_id', 'unit_id', 'komponen_id', 'tahun_ajaran_id', 'nilai', 'catatan', 'sumber', 'ujian_event_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['nilai' => 'decimal:2'];
    }
}
