<?php

namespace App\Models;

use App\Enums\MetodeSkorPotensi;
use App\Enums\RespondenPotensi;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Instrumen angket/tes potensi (Tahap 12E-1, D-188). `unit_id` null = bawaan global; baris ber-unit adalah salinan milik lembaga.
 *
 * @property int $id
 * @property int|null $unit_id
 * @property string $kode
 * @property string $jenis_analisis
 * @property string $nama
 * @property string|null $deskripsi
 * @property RespondenPotensi $responden
 * @property int|null $dimensi_ref_id
 * @property string $skala
 * @property MetodeSkorPotensi $metode_skor
 * @property float|null $ambang_dominan
 * @property bool $fallback_maks
 * @property bool $acak_soal
 * @property int|null $batas_waktu_menit
 * @property int|null $min_detik_wajar
 * @property string|null $petunjuk
 * @property string $disclaimer
 * @property string $status_validasi
 * @property int $versi
 * @property bool $aktif
 * @property int $urut
 */
class PotensiInstrumen extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'potensi_instrumen';

    protected $fillable = ['unit_id', 'kode', 'jenis_analisis', 'nama', 'deskripsi', 'responden', 'dimensi_ref_id', 'skala', 'metode_skor', 'ambang_dominan', 'fallback_maks', 'acak_soal', 'batas_waktu_menit', 'min_detik_wajar', 'petunjuk', 'disclaimer', 'status_validasi', 'versi', 'aktif', 'urut'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'unit_id' => 'integer',
            'responden' => RespondenPotensi::class,
            'dimensi_ref_id' => 'integer',
            'metode_skor' => MetodeSkorPotensi::class,
            'ambang_dominan' => 'float',
            'fallback_maks' => 'boolean',
            'acak_soal' => 'boolean',
            'batas_waktu_menit' => 'integer',
            'min_detik_wajar' => 'integer',
            'versi' => 'integer',
            'aktif' => 'boolean',
            'urut' => 'integer',
        ];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true; // baris tanpa unit = bawaan untuk semua lembaga
    }

    /**
     * Dimensi yang dipakai menghitung: milik sendiri, atau milik instrumen acuan (KM_ORTU/KM_GURU memakai dimensi KM).
     *
     * @return Collection<int, PotensiDimensi>
     */
    public function dimensiPakai(): Collection
    {
        return PotensiDimensi::query()->where('instrumen_id', $this->dimensi_ref_id ?? $this->id)->where('aktif', true)->orderBy('urut')->get();
    }

    /**
     * Butir yang dipakai: aktif dan dimensinya aktif (10 butir S ikut tersaring).
     *
     * @return Collection<int, PotensiButir>
     */
    public function butirPakai(): Collection
    {
        return PotensiButir::query()->where('instrumen_id', $this->id)->where('aktif', true)
            ->whereIn('kode_dimensi', $this->dimensiPakai()->pluck('kode'))->orderBy('no_urut')->get();
    }

    /**
     * Instrumen aktif untuk satu unit; salinan milik unit menggantikan bawaan berkode sama.
     *
     * @return Collection<int, PotensiInstrumen>
     */
    public static function untukUnit(int $unitId): Collection
    {
        return self::query()->withoutGlobalScope('unit')->where('aktif', true)->where(fn ($q) => $q->whereNull('unit_id')->orWhere('unit_id', $unitId))
            ->orderByRaw('unit_id is not null')->orderBy('versi')->get()->keyBy('kode')->sortBy('urut')->values();
    }

    public function globalBawaan(): bool
    {
        return $this->unit_id === null;
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id')->withoutGlobalScopes(['unit']);
    }

    /** @return HasMany<PotensiDimensi, $this> */
    public function dimensi(): HasMany
    {
        return $this->hasMany(PotensiDimensi::class, 'instrumen_id')->orderBy('urut');
    }

    /** @return HasMany<PotensiButir, $this> */
    public function butir(): HasMany
    {
        return $this->hasMany(PotensiButir::class, 'instrumen_id')->orderBy('no_urut');
    }

    /** @return HasMany<PotensiKategori, $this> */
    public function kategori(): HasMany
    {
        return $this->hasMany(PotensiKategori::class, 'instrumen_id')->orderBy('batas_atas');
    }
}
