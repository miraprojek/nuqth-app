<?php

namespace App\Models;

use App\Enums\StatusCetak;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Permintaan cetak massal laporan KM satu rombel (antrean, pola `rapor_cetak`).
 *
 * @property int $id
 * @property int $unit_id
 * @property int $sesi_id
 * @property int $kelas_id
 * @property StatusCetak $status
 * @property int $jumlah
 * @property int|null $durasi_ms
 * @property string|null $path
 * @property string|null $galat
 * @property Carbon|null $mulai_pada
 * @property Carbon|null $selesai_pada
 * @property int|null $created_by
 */
class PotensiCetak extends Model
{
    use HasPembuat, TerikatUnit;

    protected $table = 'potensi_cetak';

    protected $fillable = ['unit_id', 'sesi_id', 'kelas_id', 'status', 'jumlah', 'durasi_ms', 'path', 'galat', 'mulai_pada', 'selesai_pada'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'unit_id' => 'integer',
            'sesi_id' => 'integer',
            'kelas_id' => 'integer',
            'status' => StatusCetak::class,
            'jumlah' => 'integer',
            'durasi_ms' => 'integer',
            'mulai_pada' => 'datetime',
            'selesai_pada' => 'datetime',
        ];
    }

    /** @return BelongsTo<PotensiSesi, $this> */
    public function sesi(): BelongsTo
    {
        return $this->belongsTo(PotensiSesi::class, 'sesi_id')->withoutGlobalScopes(['unit']);
    }

    /** @return BelongsTo<Kelas, $this> */
    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class, 'kelas_id')->withoutGlobalScopes();
    }
}
