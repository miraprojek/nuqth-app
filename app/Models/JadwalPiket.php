<?php

namespace App\Models;

use App\Enums\Hari;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Jadwal ustadz/pegawai piket per hari per unit (SPEC §6.4).
 *
 * @property int $id
 * @property int $unit_id
 * @property Hari $hari
 * @property int $pegawai_id
 * @property string $tugas
 * @property string|null $keterangan
 * @property-read Unit $unit
 * @property-read Pegawai $pegawai
 */
class JadwalPiket extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'jadwal_piket';

    public const KOLOM = ['unit_id', 'hari', 'pegawai_id', 'tugas', 'keterangan'];

    protected $fillable = self::KOLOM;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['hari' => Hari::class];
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class)->withoutGlobalScopes();
    }
}
