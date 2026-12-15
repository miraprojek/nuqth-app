<?php

namespace App\Models;

use App\Enums\JenisHalaqah;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Kelompok halaqah tahfidz/BTQ beserta pembimbingnya (SPEC §6.7, §7.4).
 *
 * @property int $id
 * @property int $unit_id
 * @property string $nama
 * @property JenisHalaqah $jenis
 * @property int|null $pembimbing_id
 * @property string|null $jadwal
 * @property string|null $tempat
 * @property int $kapasitas
 * @property bool $is_aktif
 * @property-read Unit $unit
 * @property-read Pegawai|null $pembimbing
 */
class Halaqah extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'halaqah';

    public const KOLOM = ['unit_id', 'nama', 'jenis', 'pembimbing_id', 'jadwal', 'tempat', 'kapasitas', 'is_aktif'];

    protected $fillable = self::KOLOM;

    protected function casts(): array
    {
        return ['jenis' => JenisHalaqah::class, 'is_aktif' => 'boolean', 'kapasitas' => 'integer'];
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function pembimbing(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'pembimbing_id');
    }

    /** @return HasMany<HalaqahAnggota, $this> */
    public function anggotaAktif(): HasMany
    {
        return $this->hasMany(HalaqahAnggota::class)->whereNull('selesai');
    }

    /** @return HasMany<HalaqahAnggota, $this> */
    public function anggota(): HasMany
    {
        return $this->hasMany(HalaqahAnggota::class);
    }

    public function labelLengkap(): string
    {
        return $this->nama.($this->pembimbing?->user ? ' — '.$this->pembimbing->user->name : '');
    }
}
