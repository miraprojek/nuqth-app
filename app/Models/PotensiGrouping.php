<?php

namespace App\Models;

use App\Enums\MetodeGrouping;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Hasil auto-grouping tersimpan (riwayat); `hasil` = daftar kelompok berisi id santri.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $sesi_id
 * @property int $kelas_id
 * @property string $jenis_analisis
 * @property string $nama
 * @property MetodeGrouping $metode
 * @property int $jml_kelompok
 * @property array<string, mixed> $parameter
 * @property array<string, mixed> $hasil
 */
class PotensiGrouping extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'potensi_grouping';

    protected $fillable = ['unit_id', 'sesi_id', 'kelas_id', 'jenis_analisis', 'nama', 'metode', 'jml_kelompok', 'parameter', 'hasil'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'unit_id' => 'integer',
            'sesi_id' => 'integer',
            'kelas_id' => 'integer',
            'metode' => MetodeGrouping::class,
            'jml_kelompok' => 'integer',
            'parameter' => 'array',
            'hasil' => 'array',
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
