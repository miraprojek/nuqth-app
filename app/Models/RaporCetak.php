<?php

namespace App\Models;

use App\Enums\Semester;
use App\Enums\StatusCetak;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Satu permintaan cetak rapor PDF satu kelas yang dikerjakan di antrean (job CetakRaporKelasJob).
 *
 * @property int $id
 * @property int $kelas_id
 * @property int $tahun_ajaran_id
 * @property Semester $semester
 * @property StatusCetak $status
 * @property int $jumlah
 * @property int|null $durasi_ms
 * @property string|null $path
 * @property string|null $galat
 * @property Carbon|null $mulai_pada
 * @property Carbon|null $selesai_pada
 * @property int|null $created_by
 * @property-read Kelas $kelas
 */
class RaporCetak extends Model
{
    use HasPembuat;

    protected $table = 'rapor_cetak';

    protected $fillable = ['kelas_id', 'tahun_ajaran_id', 'semester', 'status', 'jumlah', 'durasi_ms', 'path', 'galat', 'mulai_pada', 'selesai_pada'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'semester' => Semester::class,
            'status' => StatusCetak::class,
            'jumlah' => 'integer',
            'durasi_ms' => 'integer',
            'mulai_pada' => 'datetime',
            'selesai_pada' => 'datetime',
        ];
    }

    /** @return BelongsTo<Kelas, $this> */
    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class)->withoutGlobalScopes()->withTrashed();
    }
}
