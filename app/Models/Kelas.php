<?php

namespace App\Models;

use App\Enums\ProfilJam;
use App\Enums\StatusKelasSantri;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Kelas / rombel per unit & tahun ajaran (SPEC §6.1, §7.3).
 *
 * @property int $id
 * @property int $unit_id
 * @property int $tahun_ajaran_id
 * @property int $tingkat
 * @property string $nama
 * @property int|null $wali_kelas_id
 * @property int|null $ruang_id
 * @property ProfilJam $profil_jam
 * @property int $kapasitas
 * @property-read Unit $unit
 * @property-read TahunAjaran $tahunAjaran
 * @property-read Pegawai|null $waliKelas
 * @property-read Ruang|null $ruang
 */
class Kelas extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'kelas';

    public const KOLOM = ['unit_id', 'tahun_ajaran_id', 'tingkat', 'nama', 'wali_kelas_id', 'ruang_id', 'profil_jam', 'kapasitas'];

    protected $fillable = self::KOLOM;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tingkat' => 'integer',
            'kapasitas' => 'integer',
            'profil_jam' => ProfilJam::class,
        ];
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return BelongsTo<TahunAjaran, $this> */
    public function tahunAjaran(): BelongsTo
    {
        return $this->belongsTo(TahunAjaran::class);
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function waliKelas(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'wali_kelas_id');
    }

    /** @return BelongsTo<Ruang, $this> */
    public function ruang(): BelongsTo
    {
        return $this->belongsTo(Ruang::class);
    }

    /** @return HasMany<KelasSantri, $this> */
    public function anggota(): HasMany
    {
        return $this->hasMany(KelasSantri::class);
    }

    /** @return HasMany<KelasSantri, $this> */
    public function anggotaAktif(): HasMany
    {
        return $this->hasMany(KelasSantri::class)->where('status', StatusKelasSantri::Aktif->value);
    }

    /** @return HasMany<Santri, $this> */
    public function santri(): HasMany
    {
        return $this->hasMany(Santri::class);
    }

    /** @return HasMany<MapelKelas, $this> */
    public function mapelKelas(): HasMany
    {
        return $this->hasMany(MapelKelas::class);
    }

    /** @return HasMany<Jadwal, $this> */
    public function jadwal(): HasMany
    {
        return $this->hasMany(Jadwal::class);
    }

    public function jumlahAnggotaAktif(): int
    {
        return $this->anggotaAktif()->count();
    }

    /** Mis. "7A — SMP (2026/2027)". */
    public function labelLengkap(): string
    {
        return "{$this->nama} — {$this->unit->kode} ({$this->tahunAjaran->nama})";
    }
}
