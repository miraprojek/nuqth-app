<?php

namespace App\Models;

use App\Enums\Ketercapaian;
use App\Enums\Semester;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatKelas;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Jurnal mengajar per sesi; diverifikasi wakil kurikulum (SPEC §6.4).
 *
 * @property int $id
 * @property int $jadwal_id
 * @property int $kelas_id
 * @property string|null $rombel_label
 * @property Carbon $tanggal
 * @property Semester|null $semester
 * @property int|null $pegawai_id
 * @property int|null $penugasan_pengganti_id
 * @property string $materi
 * @property int|null $rencana_ajar_id
 * @property Ketercapaian|null $ketercapaian
 * @property string|null $catatan
 * @property string|null $foto
 * @property Carbon|null $foto_waktu
 * @property float|null $latitude
 * @property float|null $longitude
 * @property int|null $akurasi_m
 * @property int|null $jarak_m
 * @property int|null $diverifikasi_oleh
 * @property Carbon|null $diverifikasi_pada
 * @property string|null $catatan_verifikasi
 * @property string $kanal
 * @property-read Jadwal $jadwal
 * @property-read Kelas $kelas
 * @property-read Pegawai|null $pengajar
 * @property-read PenugasanPengganti|null $penugasanPengganti
 * @property-read User|null $verifikator
 * @property-read RencanaAjar|null $rencanaAjar
 */
class JurnalMengajar extends Model
{
    use HasPembuat, SoftDeletes, TerikatKelas;

    protected $table = 'jurnal_mengajar';

    public const KOLOM = [
        'jadwal_id', 'kelas_id', 'rombel_label', 'tanggal', 'semester', 'pegawai_id', 'penugasan_pengganti_id', 'materi', 'rencana_ajar_id', 'ketercapaian', 'catatan',
        'foto', 'foto_waktu', 'latitude', 'longitude', 'akurasi_m', 'jarak_m',
    ];

    protected $fillable = [...self::KOLOM, 'diverifikasi_oleh', 'diverifikasi_pada', 'catatan_verifikasi', 'kanal'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal' => 'date', 'diverifikasi_pada' => 'datetime', 'foto_waktu' => 'datetime', 'semester' => Semester::class, 'ketercapaian' => Ketercapaian::class,
            'latitude' => 'float', 'longitude' => 'float', 'akurasi_m' => 'integer', 'jarak_m' => 'integer', 'rencana_ajar_id' => 'integer',
        ];
    }

    public function sudahDiverifikasi(): bool
    {
        return $this->diverifikasi_pada !== null;
    }

    /** Ada foto tetapi lokasinya tidak terbaca: ditandai untuk verifikator. */
    public function tanpaGps(): bool
    {
        return $this->foto !== null && $this->latitude === null;
    }

    /** Rombel terkunci saat jurnal diisi; jurnal lama memakai nama kelasnya. */
    public function rombel(): string
    {
        return $this->rombel_label ?? $this->kelas->nama;
    }

    /** @return BelongsToMany<SilabusButir, $this> */
    public function butir(): BelongsToMany
    {
        return $this->belongsToMany(SilabusButir::class, 'jurnal_mengajar_butir')->withTrashed()->orderBy('silabus_id')->orderBy('semester')->orderBy('urutan');
    }

    /** @return BelongsTo<RencanaAjar, $this> */
    public function rencanaAjar(): BelongsTo
    {
        return $this->belongsTo(RencanaAjar::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<Jadwal, $this> */
    public function jadwal(): BelongsTo
    {
        return $this->belongsTo(Jadwal::class);
    }

    /** @return BelongsTo<Kelas, $this> */
    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class);
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function pengajar(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'pegawai_id')->withoutGlobalScopes();
    }

    /** @return BelongsTo<PenugasanPengganti, $this> */
    public function penugasanPengganti(): BelongsTo
    {
        return $this->belongsTo(PenugasanPengganti::class);
    }

    /** @return BelongsTo<User, $this> */
    public function verifikator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diverifikasi_oleh');
    }
}
