<?php

namespace App\Models;

use App\Enums\JalurKurikulum;
use App\Enums\Semester;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Master silabus per mapel, tahun ajaran, jalur, dan tingkat (Tahap 12B, D-140).
 *
 * @property int $id
 * @property int $unit_id
 * @property int $mapel_id
 * @property string $tahun_ajaran
 * @property JalurKurikulum $jalur
 * @property int $tingkat
 * @property int $tingkat_akhir
 * @property string|null $tujuan_pembelajaran
 * @property string|null $kitab_pegangan
 * @property int|null $bobot_sks
 * @property int|null $hishoh_per_pekan
 * @property int|null $target_pertemuan_ganjil
 * @property int|null $target_pertemuan_genap
 * @property-read Mapel $mapel
 */
class Silabus extends Model
{
    use HasPembuat, TerikatUnit;

    protected $table = 'silabus';

    public const KOLOM = ['unit_id', 'mapel_id', 'tahun_ajaran', 'jalur', 'tingkat', 'tingkat_akhir', 'tujuan_pembelajaran', 'kitab_pegangan', 'bobot_sks', 'hishoh_per_pekan', 'target_pertemuan_ganjil', 'target_pertemuan_genap'];

    protected $fillable = self::KOLOM;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'jalur' => JalurKurikulum::class,
            'tingkat' => 'integer',
            'tingkat_akhir' => 'integer',
            'bobot_sks' => 'integer',
            'hishoh_per_pekan' => 'integer',
            'target_pertemuan_ganjil' => 'integer',
            'target_pertemuan_genap' => 'integer',
        ];
    }

    /** @return BelongsTo<Mapel, $this> */
    public function mapel(): BelongsTo
    {
        return $this->belongsTo(Mapel::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return HasMany<SilabusButir, $this> */
    public function butir(): HasMany
    {
        return $this->hasMany(SilabusButir::class)->orderBy('semester')->orderBy('urutan')->orderBy('id');
    }

    public function target(Semester $semester): ?int
    {
        return $semester === Semester::Ganjil ? $this->target_pertemuan_ganjil : $this->target_pertemuan_genap;
    }

    public function labelTingkat(): string
    {
        return $this->jalur->labelTingkat($this->tingkat, $this->tingkat_akhir);
    }
}
