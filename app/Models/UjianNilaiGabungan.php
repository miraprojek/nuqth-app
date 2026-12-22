<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Nilai gabungan Lisan + Tulis + CBT per santri × mapel-kelas, dasar Rapor 2 Versi (Tahap 12C-2, D-158).
 *
 * @property int $id
 * @property int $ujian_event_id
 * @property int $santri_id
 * @property int $mapel_kelas_id
 * @property int $komponen_nilai_id
 * @property string|null $tulis
 * @property string|null $lisan
 * @property string|null $cbt
 * @property string $gabungan
 * @property array<string, int> $bobot
 * @property Carbon $disinkron_pada
 * @property-read UjianEvent $event
 * @property-read Santri $santri
 * @property-read MapelKelas $mapelKelas
 */
class UjianNilaiGabungan extends Model
{
    use HasPembuat;

    protected $table = 'ujian_nilai_gabungan';

    protected $fillable = ['ujian_event_id', 'santri_id', 'mapel_kelas_id', 'komponen_nilai_id', 'tulis', 'lisan', 'cbt', 'gabungan', 'bobot', 'disinkron_pada'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tulis' => 'decimal:2',
            'lisan' => 'decimal:2',
            'cbt' => 'decimal:2',
            'gabungan' => 'decimal:2',
            'bobot' => 'array',
            'disinkron_pada' => 'datetime',
        ];
    }

    /** @return BelongsTo<UjianEvent, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(UjianEvent::class, 'ujian_event_id')->withoutGlobalScopes();
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes()->withTrashed();
    }

    /** @return BelongsTo<MapelKelas, $this> */
    public function mapelKelas(): BelongsTo
    {
        return $this->belongsTo(MapelKelas::class, 'mapel_kelas_id')->withoutGlobalScopes();
    }
}
