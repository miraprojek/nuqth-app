<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatKelas;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Jurnal mengajar per sesi; diverifikasi wakil kurikulum (SPEC §6.4).
 *
 * @property int $id
 * @property int $jadwal_id
 * @property int $kelas_id
 * @property Carbon $tanggal
 * @property int|null $pegawai_id
 * @property int|null $penugasan_pengganti_id
 * @property string $materi
 * @property string|null $catatan
 * @property int|null $diverifikasi_oleh
 * @property Carbon|null $diverifikasi_pada
 * @property string|null $catatan_verifikasi
 * @property string $kanal
 * @property-read Jadwal $jadwal
 * @property-read Kelas $kelas
 * @property-read Pegawai|null $pengajar
 * @property-read PenugasanPengganti|null $penugasanPengganti
 * @property-read User|null $verifikator
 */
class JurnalMengajar extends Model
{
    use HasPembuat, SoftDeletes, TerikatKelas;

    protected $table = 'jurnal_mengajar';

    public const KOLOM = ['jadwal_id', 'kelas_id', 'tanggal', 'pegawai_id', 'penugasan_pengganti_id', 'materi', 'catatan'];

    protected $fillable = [...self::KOLOM, 'diverifikasi_oleh', 'diverifikasi_pada', 'catatan_verifikasi', 'kanal'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['tanggal' => 'date', 'diverifikasi_pada' => 'datetime'];
    }

    public function sudahDiverifikasi(): bool
    {
        return $this->diverifikasi_pada !== null;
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
