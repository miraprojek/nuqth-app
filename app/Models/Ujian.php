<?php

namespace App\Models;

use App\Enums\JenisUjian;
use App\Enums\ModeUjian;
use App\Enums\Semester;
use App\Enums\StatusUjian;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Ujian/kuis (SPEC §6.5): UH, PTS, PAS, kuis, lisan; mode CBT dengan token sesi, acak soal/opsi.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $mapel_id
 * @property int $tahun_ajaran_id
 * @property Semester $semester
 * @property int|null $pegawai_id
 * @property string $judul
 * @property JenisUjian $jenis
 * @property ModeUjian $mode
 * @property int $durasi_menit
 * @property Carbon|null $mulai
 * @property Carbon|null $selesai
 * @property string|null $token
 * @property bool $acak_soal
 * @property bool $acak_opsi
 * @property bool $tampilkan_nilai
 * @property int|null $komponen_nilai_id
 * @property StatusUjian $status
 * @property array<string, mixed>|null $analisis
 * @property Carbon|null $analisis_pada
 * @property int|null $created_by
 * @property-read Mapel $mapel
 * @property-read Unit $unit
 * @property-read Pegawai|null $pembuat
 * @property-read KomponenNilai|null $komponen
 * @property-read Collection<int, UjianKelas> $kelas
 * @property-read Collection<int, UjianSoal> $butir
 * @property-read Collection<int, UjianPeserta> $peserta
 */
class Ujian extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'ujian';

    public const KOLOM = ['unit_id', 'mapel_id', 'tahun_ajaran_id', 'semester', 'judul', 'jenis', 'mode', 'durasi_menit', 'mulai', 'selesai', 'acak_soal', 'acak_opsi', 'tampilkan_nilai', 'komponen_nilai_id'];

    protected $fillable = [...self::KOLOM, 'pegawai_id', 'token', 'status', 'analisis', 'analisis_pada'];

    protected $hidden = ['token'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'semester' => Semester::class,
            'jenis' => JenisUjian::class,
            'mode' => ModeUjian::class,
            'status' => StatusUjian::class,
            'durasi_menit' => 'integer',
            'mulai' => 'datetime',
            'selesai' => 'datetime',
            'acak_soal' => 'boolean',
            'acak_opsi' => 'boolean',
            'tampilkan_nilai' => 'boolean',
            'analisis' => 'array',
            'analisis_pada' => 'datetime',
        ];
    }

    /** @return BelongsTo<Mapel, $this> */
    public function mapel(): BelongsTo
    {
        return $this->belongsTo(Mapel::class)->withoutGlobalScopes()->withTrashed();
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'pegawai_id')->withoutGlobalScopes();
    }

    /** @return BelongsTo<KomponenNilai, $this> */
    public function komponen(): BelongsTo
    {
        return $this->belongsTo(KomponenNilai::class, 'komponen_nilai_id')->withoutGlobalScopes()->withTrashed();
    }

    /** @return HasMany<UjianKelas, $this> */
    public function kelas(): HasMany
    {
        return $this->hasMany(UjianKelas::class);
    }

    /** @return HasMany<UjianSoal, $this> */
    public function butir(): HasMany
    {
        return $this->hasMany(UjianSoal::class)->orderBy('urutan');
    }

    /** @return HasMany<UjianPeserta, $this> */
    public function peserta(): HasMany
    {
        return $this->hasMany(UjianPeserta::class);
    }

    /** Jendela waktu ujian sedang terbuka (status terbit, di antara mulai–selesai bila diisi). */
    public function sedangDibuka(?Carbon $pada = null): bool
    {
        $pada ??= now();

        return $this->status === StatusUjian::Terbit
            && ($this->mulai === null || $pada->greaterThanOrEqualTo($this->mulai))
            && ($this->selesai === null || $pada->lessThanOrEqualTo($this->selesai));
    }
}
