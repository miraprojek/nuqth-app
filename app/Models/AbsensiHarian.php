<?php

namespace App\Models;

use App\Enums\MetodeAbsen;
use App\Enums\StatusKehadiran;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatKelas;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Absensi harian santri: satu baris per santri per tanggal (SPEC §6.4, §7.3).
 *
 * @property int $id
 * @property int $unit_id
 * @property int $kelas_id
 * @property int $santri_id
 * @property Carbon $tanggal
 * @property StatusKehadiran $status
 * @property string|null $keterangan
 * @property string|null $bukti
 * @property MetodeAbsen $metode
 * @property string $kanal
 * @property int|null $izin_santri_id
 * @property int|null $dicatat_oleh
 * @property-read Santri $santri
 * @property-read Kelas $kelas
 */
class AbsensiHarian extends Model
{
    use HasPembuat, SoftDeletes, TerikatKelas, TerikatUnit;

    protected $table = 'absensi_harian';

    protected $fillable = [
        'unit_id', 'kelas_id', 'santri_id', 'tanggal', 'status', 'keterangan', 'bukti', 'metode', 'kanal',
        'izin_santri_id', 'dicatat_oleh',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['tanggal' => 'date', 'status' => StatusKehadiran::class, 'metode' => MetodeAbsen::class];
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
