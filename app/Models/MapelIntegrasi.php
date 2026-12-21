<?php

namespace App\Models;

use App\Enums\ModeIntegrasi;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pemetaan mapel tumpang tindih / terintegrasi per tahun ajaran (D-139). Periode disimpan sebagai NAMA
 * tahun ajaran karena mapel induk biasanya milik unit lain.
 *
 * @property int $id
 * @property int $mapel_id
 * @property int $mapel_induk_id
 * @property ModeIntegrasi $mode
 * @property string $tahun_ajaran
 * @property-read Mapel $mapel
 * @property-read Mapel $induk
 */
class MapelIntegrasi extends Model
{
    use HasPembuat;

    protected $table = 'mapel_integrasi';

    protected $fillable = ['mapel_id', 'mapel_induk_id', 'mode', 'tahun_ajaran'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['mode' => ModeIntegrasi::class];
    }

    /** @return BelongsTo<Mapel, $this> */
    public function mapel(): BelongsTo
    {
        return $this->belongsTo(Mapel::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<Mapel, $this> */
    public function induk(): BelongsTo
    {
        return $this->belongsTo(Mapel::class, 'mapel_induk_id')->withoutGlobalScopes();
    }

    /**
     * Mapel formal sumber nilai untuk tiap mapel pondok pada tahun ajaran ini.
     *
     * @param  list<int>  $mapelIds
     * @return array<int, list<int>> mapel_id => mapel_induk_id
     */
    public static function rujukanNilai(array $mapelIds, string $tahunAjaran): array
    {
        $hasil = [];

        foreach (self::query()->whereIn('mapel_id', $mapelIds)->where('mode', ModeIntegrasi::NilaiRujukan->value)->where('tahun_ajaran', $tahunAjaran)->get() as $r) {
            $hasil[$r->mapel_id][] = $r->mapel_induk_id;
        }

        return $hasil;
    }
}
