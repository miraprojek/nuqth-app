<?php

namespace App\Models;

use App\Enums\JenisKelamin;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pos ujian lisan tetap: satu mata uji × putra/putri. `template_json` = salinan template saat pos disimpan (Tahap 12C-2).
 *
 * @property int $id
 * @property int $ujian_event_id
 * @property int $mapel_id
 * @property JenisKelamin $jk
 * @property string $kode
 * @property int|null $ruang_id
 * @property int $maks_penguji
 * @property int $menit
 * @property int $per_giliran
 * @property int $ujian_lisan_template_id
 * @property array{bahasa: string, skala_min: int, skala_maks: int, aspek: list<array{kode: string, nama: string, nama_arab: string|null}>, predikat: list<array{min: float|int, nama: string, nama_arab: string|null}>|null} $template_json
 * @property int $urutan
 * @property-read UjianEvent $event
 * @property-read Mapel $mapel
 * @property-read Ruang|null $ruang
 * @property-read UjianLisanTemplate $template
 * @property-read Collection<int, UjianLisanMajelis> $majelis
 * @property-read Collection<int, UjianLisanPenguji> $penguji
 */
class UjianLisanPos extends Model
{
    use HasPembuat;

    protected $table = 'ujian_lisan_pos';

    protected $fillable = ['ujian_event_id', 'mapel_id', 'jk', 'kode', 'ruang_id', 'maks_penguji', 'menit', 'per_giliran', 'ujian_lisan_template_id', 'template_json', 'urutan'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'jk' => JenisKelamin::class,
            'maks_penguji' => 'integer',
            'menit' => 'integer',
            'per_giliran' => 'integer',
            'template_json' => 'array',
            'urutan' => 'integer',
        ];
    }

    /** @return BelongsTo<UjianEvent, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(UjianEvent::class, 'ujian_event_id')->withoutGlobalScopes();
    }

    /** @return BelongsTo<Mapel, $this> */
    public function mapel(): BelongsTo
    {
        return $this->belongsTo(Mapel::class)->withoutGlobalScopes()->withTrashed();
    }

    /** @return BelongsTo<Ruang, $this> */
    public function ruang(): BelongsTo
    {
        return $this->belongsTo(Ruang::class, 'ruang_id')->withoutGlobalScopes()->withTrashed();
    }

    /** @return BelongsTo<UjianLisanTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(UjianLisanTemplate::class, 'ujian_lisan_template_id')->withTrashed();
    }

    /** @return HasMany<UjianLisanMajelis, $this> */
    public function majelis(): HasMany
    {
        return $this->hasMany(UjianLisanMajelis::class);
    }

    /** @return HasMany<UjianLisanPenguji, $this> */
    public function penguji(): HasMany
    {
        return $this->hasMany(UjianLisanPenguji::class);
    }
}
