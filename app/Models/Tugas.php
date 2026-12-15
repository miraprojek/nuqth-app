<?php

namespace App\Models;

use App\Enums\Semester;
use App\Enums\StatusTugas;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Tugas dari ustadz untuk satu mapel-kelas (SPEC §6.5). Kuis memakai Ujian berjenis kuis.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $mapel_kelas_id
 * @property int|null $pegawai_id
 * @property Semester $semester
 * @property string $judul
 * @property string $instruksi
 * @property Carbon $tenggat
 * @property int|null $komponen_nilai_id
 * @property string|null $lampiran
 * @property StatusTugas $status
 * @property int|null $created_by
 * @property-read MapelKelas $mapelKelas
 * @property-read KomponenNilai|null $komponen
 * @property-read Collection<int, TugasKumpul> $kumpul
 */
class Tugas extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'tugas';

    public const KOLOM = ['mapel_kelas_id', 'judul', 'instruksi', 'tenggat', 'komponen_nilai_id', 'lampiran', 'status'];

    protected $fillable = [...self::KOLOM, 'unit_id', 'pegawai_id', 'semester'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'semester' => Semester::class,
            'status' => StatusTugas::class,
            'tenggat' => 'datetime',
        ];
    }

    /** @return BelongsTo<MapelKelas, $this> */
    public function mapelKelas(): BelongsTo
    {
        return $this->belongsTo(MapelKelas::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<KomponenNilai, $this> */
    public function komponen(): BelongsTo
    {
        return $this->belongsTo(KomponenNilai::class, 'komponen_nilai_id')->withoutGlobalScopes()->withTrashed();
    }

    /** @return HasMany<TugasKumpul, $this> */
    public function kumpul(): HasMany
    {
        return $this->hasMany(TugasKumpul::class);
    }
}
