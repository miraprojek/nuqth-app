<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Nilai ujian akhir per santri × mapel (Tahap 12D-2): jalur `formal` = Ujian Sekolah, `pondok_tmi` = Ujian Niha'i (D-186). `nilai` null = tidak diujikan.
 *
 * @property int $id
 * @property int $santri_id
 * @property int $unit_id
 * @property string $jalur
 * @property int $mapel_id
 * @property int $tahun_ajaran_id
 * @property string|null $nilai
 * @property string $sumber
 * @property int|null $ujian_event_id
 * @property-read Unit $unit
 */
class NilaiUjianSekolah extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'nilai_ujian_sekolah';

    protected $fillable = ['santri_id', 'unit_id', 'jalur', 'mapel_id', 'tahun_ajaran_id', 'nilai', 'sumber', 'ujian_event_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['nilai' => 'decimal:2'];
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes(['unit', 'kelas'])->withTrashed();
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return BelongsTo<Mapel, $this> */
    public function mapel(): BelongsTo
    {
        return $this->belongsTo(Mapel::class)->withoutGlobalScopes()->withTrashed();
    }
}
