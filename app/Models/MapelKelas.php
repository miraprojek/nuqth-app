<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Support\AksesUnit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Mapel yang diajarkan di sebuah kelas beserta ustadz pengampunya (SPEC §7.3).
 *
 * @property int $id
 * @property int $kelas_id
 * @property int $mapel_id
 * @property int|null $pegawai_id
 * @property int $jam_per_minggu
 * @property-read Kelas $kelas
 * @property-read Mapel $mapel
 * @property-read Pegawai|null $pengampu
 */
class MapelKelas extends Model
{
    use HasPembuat;

    protected $table = 'mapel_kelas';

    protected $fillable = ['kelas_id', 'mapel_id', 'pegawai_id', 'jam_per_minggu'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['jam_per_minggu' => 'integer'];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('unit', function (Builder $query): void {
            if (AksesUnit::idsTerbatasSaatIni() !== null) {
                $query->whereHas('kelas');
            }
        });
    }

    /** @return BelongsTo<Kelas, $this> */
    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class);
    }

    /** @return BelongsTo<Mapel, $this> */
    public function mapel(): BelongsTo
    {
        return $this->belongsTo(Mapel::class)->withTrashed();
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function pengampu(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'pegawai_id');
    }

    /** @return HasMany<Jadwal, $this> */
    public function jadwal(): HasMany
    {
        return $this->hasMany(Jadwal::class);
    }
}
