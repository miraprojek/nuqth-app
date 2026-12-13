<?php

namespace App\Models;

use App\Enums\Hari;
use App\Models\Concerns\HasPembuat;
use App\Support\AksesUnit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu slot jadwal pelajaran (SPEC §7.3).
 *
 * @property int $id
 * @property int $kelas_id
 * @property int $mapel_kelas_id
 * @property Hari $hari
 * @property int $jam_pelajaran_id
 * @property int|null $ruang_id
 * @property-read Kelas $kelas
 * @property-read MapelKelas $mapelKelas
 * @property-read JamPelajaran $jamPelajaran
 * @property-read Ruang|null $ruang
 */
class Jadwal extends Model
{
    use HasPembuat;

    protected $table = 'jadwal';

    public const KOLOM = ['kelas_id', 'mapel_kelas_id', 'hari', 'jam_pelajaran_id', 'ruang_id'];

    protected $fillable = self::KOLOM;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['hari' => Hari::class];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('unit', function (Builder $query): void {
            if (AksesUnit::idsTerbatasSaatIni() !== null) {
                $query->whereHas('kelas');
            }
        });
    }

    /** @return BelongsTo<Kelas, $this> */
    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class);
    }

    /** @return BelongsTo<MapelKelas, $this> */
    public function mapelKelas(): BelongsTo
    {
        return $this->belongsTo(MapelKelas::class);
    }

    /** @return BelongsTo<JamPelajaran, $this> */
    public function jamPelajaran(): BelongsTo
    {
        return $this->belongsTo(JamPelajaran::class)->withTrashed();
    }

    /** @return BelongsTo<Ruang, $this> */
    public function ruang(): BelongsTo
    {
        return $this->belongsTo(Ruang::class);
    }
}
