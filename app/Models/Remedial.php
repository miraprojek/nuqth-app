<?php

namespace App\Models;

use App\Enums\Semester;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Hasil remedial untuk santri di bawah KKM/KKTP (SPEC §6.6 Ketuntasan). Nilai akhir dibatasi KKM (D-056).
 *
 * @property int $id
 * @property int $santri_id
 * @property int $mapel_kelas_id
 * @property int $tahun_ajaran_id
 * @property Semester $semester
 * @property string $nilai_awal
 * @property string $nilai_remedial
 * @property string $nilai_akhir
 * @property Carbon $tanggal
 * @property string|null $catatan
 * @property-read Santri $santri
 * @property-read MapelKelas $mapelKelas
 */
class Remedial extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'remedial';

    protected $fillable = ['santri_id', 'mapel_kelas_id', 'tahun_ajaran_id', 'semester', 'nilai_awal', 'nilai_remedial', 'nilai_akhir', 'tanggal', 'catatan'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'semester' => Semester::class,
            'nilai_awal' => 'decimal:2',
            'nilai_remedial' => 'decimal:2',
            'nilai_akhir' => 'decimal:2',
            'tanggal' => 'date',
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
}
