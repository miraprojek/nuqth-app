<?php

namespace App\Models;

use App\Enums\RespondenPotensi;
use App\Enums\Semester;
use App\Enums\StatusSantri;
use App\Enums\StatusSesiPotensi;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Sesi pengisian angket potensi untuk beberapa rombel (Tahap 12E-1).
 *
 * @property int $id
 * @property int $unit_id
 * @property int $tahun_ajaran_id
 * @property Semester $semester
 * @property int $instrumen_id
 * @property string $nama
 * @property RespondenPotensi $responden
 * @property list<int> $kelas_ids
 * @property Carbon|null $mulai
 * @property Carbon|null $selesai
 * @property bool $acak_soal
 * @property bool $tampil_hasil
 * @property StatusSesiPotensi $status
 */
class PotensiSesi extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'potensi_sesi';

    protected $fillable = ['unit_id', 'tahun_ajaran_id', 'semester', 'instrumen_id', 'nama', 'responden', 'kelas_ids', 'mulai', 'selesai', 'acak_soal', 'tampil_hasil', 'status'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'unit_id' => 'integer',
            'tahun_ajaran_id' => 'integer',
            'semester' => Semester::class,
            'instrumen_id' => 'integer',
            'responden' => RespondenPotensi::class,
            'kelas_ids' => 'array',
            'mulai' => 'datetime',
            'selesai' => 'datetime',
            'acak_soal' => 'boolean',
            'tampil_hasil' => 'boolean',
            'status' => StatusSesiPotensi::class,
        ];
    }

    /** Menit toleransi setelah jadwal selesai supaya jawaban yang sedang dikirim tidak hilang. */
    public const TENGGANG_MENIT = 5;

    /** @return 'NONAKTIF'|'BELUM_MULAI'|'BERLANGSUNG'|'BERAKHIR' */
    public function jendela(): string
    {
        return match (true) {
            $this->status !== StatusSesiPotensi::Aktif => 'NONAKTIF',
            $this->mulai !== null && now()->lt($this->mulai) => 'BELUM_MULAI',
            $this->selesai !== null && now()->gt($this->selesai->copy()->addMinutes(self::TENGGANG_MENIT)) => 'BERAKHIR',
            default => 'BERLANGSUNG',
        };
    }

    /**
     * Peserta sesi, unik per santri walau ia anggota rombel pondok dan formal yang sama-sama dipilih (D-190).
     *
     * @param  list<int>|null  $kelasIds  batasi ke sebagian rombel sesi
     * @return Collection<int, Santri>
     */
    public function peserta(?array $kelasIds = null): Collection
    {
        $ids = $kelasIds === null ? $this->kelas_ids : array_values(array_intersect($this->kelas_ids, $kelasIds));

        return Santri::query()->withoutGlobalScopes()->whereNull('santri.deleted_at')->where('santri.status', StatusSantri::Aktif->value)
            ->anggotaRombel($ids)->orderBy('nama')->orderBy('id')->get()->unique('id')->values();
    }

    public function punyaPeserta(int $santriId): bool
    {
        return Santri::query()->withoutGlobalScopes()->whereNull('santri.deleted_at')->where('santri.status', StatusSantri::Aktif->value)
            ->anggotaRombel($this->kelas_ids)->whereKey($santriId)->exists();
    }

    /** @return Collection<int, Kelas> */
    public function kelas(): Collection
    {
        return Kelas::query()->withoutGlobalScopes()->whereIn('id', $this->kelas_ids)->orderBy('tingkat')->orderBy('nama')->get();
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id')->withoutGlobalScopes(['unit']);
    }

    /** @return BelongsTo<TahunAjaran, $this> */
    public function tahunAjaran(): BelongsTo
    {
        return $this->belongsTo(TahunAjaran::class, 'tahun_ajaran_id')->withoutGlobalScopes();
    }

    /** @return BelongsTo<PotensiInstrumen, $this> */
    public function instrumen(): BelongsTo
    {
        return $this->belongsTo(PotensiInstrumen::class, 'instrumen_id')->withoutGlobalScopes(['unit']);
    }

    /** @return HasMany<PotensiLembar, $this> */
    public function lembar(): HasMany
    {
        return $this->hasMany(PotensiLembar::class, 'sesi_id')->withoutGlobalScope('unit');
    }

    /** @return HasMany<PotensiHasil, $this> */
    public function hasil(): HasMany
    {
        return $this->hasMany(PotensiHasil::class, 'sesi_id')->withoutGlobalScope('unit');
    }
}
