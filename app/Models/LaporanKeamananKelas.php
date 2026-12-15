<?php

namespace App\Models;

use App\Enums\StatusLaporanKeamanan;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Laporan petugas keamanan: santri yang tidak ada di kelas → diteruskan ke BK (SPEC §6.4).
 *
 * @property int $id
 * @property int $unit_id
 * @property int $kelas_id
 * @property int|null $jadwal_id
 * @property Carbon $tanggal
 * @property string $jam
 * @property int|null $pelapor_id
 * @property string|null $catatan
 * @property StatusLaporanKeamanan $status
 * @property int|null $ditangani_oleh
 * @property Carbon|null $ditangani_pada
 * @property string|null $tindak_lanjut
 * @property-read Kelas $kelas
 * @property-read Jadwal|null $jadwal
 * @property-read User|null $pelapor
 * @property-read User|null $penangan
 */
class LaporanKeamananKelas extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'laporan_keamanan_kelas';

    protected $fillable = [
        'unit_id', 'kelas_id', 'jadwal_id', 'tanggal', 'jam', 'pelapor_id', 'catatan', 'status',
        'ditangani_oleh', 'ditangani_pada', 'tindak_lanjut',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['tanggal' => 'date', 'status' => StatusLaporanKeamanan::class, 'ditangani_pada' => 'datetime'];
    }

    /** @return BelongsTo<Kelas, $this> */
    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class)->withTrashed();
    }

    /** @return BelongsTo<Jadwal, $this> */
    public function jadwal(): BelongsTo
    {
        return $this->belongsTo(Jadwal::class);
    }

    /** @return BelongsTo<User, $this> */
    public function pelapor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pelapor_id');
    }

    /** @return BelongsTo<User, $this> */
    public function penangan(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ditangani_oleh');
    }

    /** @return HasMany<LaporanKeamananSantri, $this> */
    public function santri(): HasMany
    {
        return $this->hasMany(LaporanKeamananSantri::class, 'laporan_id');
    }
}
