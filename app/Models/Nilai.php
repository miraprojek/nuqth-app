<?php

namespace App\Models;

use App\Enums\Semester;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Nilai satu komponen untuk satu santri pada satu mapel-kelas per semester (SPEC §7.3).
 * Ditulis hanya lewat Action Akademik\SimpanNilai; terkunci setelah difinalkan.
 *
 * @property int $id
 * @property int $santri_id
 * @property int $mapel_kelas_id
 * @property int $komponen_nilai_id
 * @property int $tahun_ajaran_id
 * @property Semester $semester
 * @property string|null $angka
 * @property string|null $deskripsi
 * @property bool $dikunci
 * @property-read Santri $santri
 * @property-read MapelKelas $mapelKelas
 * @property-read KomponenNilai $komponen
 */
class Nilai extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'nilai';

    protected $fillable = ['santri_id', 'mapel_kelas_id', 'komponen_nilai_id', 'tahun_ajaran_id', 'semester', 'angka', 'deskripsi', 'dikunci'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'semester' => Semester::class,
            'angka' => 'decimal:2',
            'dikunci' => 'boolean',
        ];
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes();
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
}
