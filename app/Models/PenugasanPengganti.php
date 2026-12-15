<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Support\AksesUnit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Ustadz pengganti untuk satu sesi pada satu tanggal (SPEC §6.4 kelas kosong → tugaskan pengganti).
 *
 * @property int $id
 * @property int $jadwal_id
 * @property int $kelas_id
 * @property Carbon $tanggal
 * @property int|null $pegawai_asal_id
 * @property int $pegawai_pengganti_id
 * @property string $alasan
 * @property int|null $ditugaskan_oleh
 * @property-read Jadwal $jadwal
 * @property-read Kelas $kelas
 * @property-read Pegawai|null $asal
 * @property-read Pegawai $pengganti
 */
class PenugasanPengganti extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'penugasan_pengganti';

    public const KOLOM = ['jadwal_id', 'kelas_id', 'tanggal', 'pegawai_asal_id', 'pegawai_pengganti_id', 'alasan'];

    protected $fillable = [...self::KOLOM, 'ditugaskan_oleh'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['tanggal' => 'date'];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('unit', function (Builder $query): void {
            if (AksesUnit::idsTerbatasSaatIni() !== null) {
                $query->whereHas('kelas');
            }
        });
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
    public function asal(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'pegawai_asal_id')->withoutGlobalScopes();
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function pengganti(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'pegawai_pengganti_id')->withoutGlobalScopes();
    }
}
