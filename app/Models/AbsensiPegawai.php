<?php

namespace App\Models;

use App\Enums\MetodeAbsen;
use App\Enums\StatusAbsenPegawai;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Absensi ustadz/tendik; rekapnya dipakai honor (SPEC §6.4, §7.5). Fase 3A: manual.
 *
 * @property int $id
 * @property int $pegawai_id
 * @property int|null $unit_id
 * @property Carbon $tanggal
 * @property StatusAbsenPegawai $status
 * @property string|null $jam_masuk
 * @property string|null $jam_pulang
 * @property MetodeAbsen $metode
 * @property string|null $keterangan
 * @property string $kanal
 * @property int|null $dicatat_oleh
 * @property-read Pegawai $pegawai
 */
class AbsensiPegawai extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'absensi_pegawai';

    protected $fillable = [
        'pegawai_id', 'unit_id', 'tanggal', 'status', 'jam_masuk', 'jam_pulang', 'metode', 'keterangan', 'kanal', 'dicatat_oleh',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['tanggal' => 'date', 'status' => StatusAbsenPegawai::class, 'metode' => MetodeAbsen::class];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class)->withoutGlobalScopes();
    }
}
