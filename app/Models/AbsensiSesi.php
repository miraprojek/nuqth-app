<?php

namespace App\Models;

use App\Enums\MetodeAbsen;
use App\Enums\StatusKehadiran;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatKelas;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Absensi per sesi/jam pelajaran oleh ustadz (SPEC §6.4, §7.3).
 *
 * @property int $id
 * @property int $jadwal_id
 * @property int $kelas_id
 * @property int $santri_id
 * @property Carbon $tanggal
 * @property StatusKehadiran $status
 * @property MetodeAbsen $metode
 * @property Carbon|null $waktu_scan
 * @property string|null $keterangan
 * @property string|null $bukti
 * @property string $kanal
 * @property int|null $izin_santri_id
 * @property int|null $dicatat_oleh
 * @property-read Jadwal $jadwal
 * @property-read Santri $santri
 * @property-read Kelas $kelas
 */
class AbsensiSesi extends Model
{
    use HasPembuat, SoftDeletes, TerikatKelas;

    protected $table = 'absensi_sesi';

    protected $fillable = [
        'jadwal_id', 'kelas_id', 'santri_id', 'tanggal', 'status', 'metode', 'waktu_scan', 'keterangan', 'bukti',
        'kanal', 'izin_santri_id', 'dicatat_oleh',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'status' => StatusKehadiran::class,
            'metode' => MetodeAbsen::class,
            'waktu_scan' => 'datetime',
        ];
    }

    /** @return BelongsTo<Jadwal, $this> */
    public function jadwal(): BelongsTo
    {
        return $this->belongsTo(Jadwal::class);
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScope('kelas');
    }

    /** @return BelongsTo<Kelas, $this> */
    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class);
    }
}
