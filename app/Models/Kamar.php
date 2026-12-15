<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Kamar asrama + musyrif penanggung jawab (SPEC §6.7). Cakupan unit mengikuti gedung.
 *
 * @property int $id
 * @property int $asrama_gedung_id
 * @property string $nama
 * @property string|null $lantai
 * @property int $kapasitas
 * @property int|null $musyrif_id
 * @property bool $is_aktif
 * @property-read AsramaGedung $gedung
 * @property-read Pegawai|null $musyrif
 */
class Kamar extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'kamar';

    public const KOLOM = ['asrama_gedung_id', 'nama', 'lantai', 'kapasitas', 'musyrif_id', 'is_aktif'];

    protected $fillable = self::KOLOM;

    protected function casts(): array
    {
        return ['is_aktif' => 'boolean', 'kapasitas' => 'integer'];
    }

    /** @return BelongsTo<AsramaGedung, $this> */
    public function gedung(): BelongsTo
    {
        return $this->belongsTo(AsramaGedung::class, 'asrama_gedung_id')->withoutGlobalScopes(['unit', 'kelas']);
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function musyrif(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'musyrif_id');
    }

    /** @return HasMany<KamarPenghuni, $this> */
    public function penghuni(): HasMany
    {
        return $this->hasMany(KamarPenghuni::class);
    }

    /** @return HasMany<KamarPenghuni, $this> */
    public function penghuniAktif(): HasMany
    {
        return $this->hasMany(KamarPenghuni::class)->whereNull('selesai');
    }

    public function labelLengkap(): string
    {
        return $this->gedung->nama.' · '.$this->nama;
    }
}
