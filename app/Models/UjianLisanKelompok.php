<?php

namespace App\Models;

use App\Enums\JenisKelamin;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kelompok tetap peserta ujian lisan, terpisah putra/putri (Tahap 12C-2).
 *
 * @property int $id
 * @property int $ujian_event_id
 * @property JenisKelamin $jk
 * @property string $nama
 * @property int $urutan
 * @property-read UjianEvent $event
 * @property-read Collection<int, UjianEventPeserta> $peserta
 * @property-read Collection<int, UjianLisanMajelis> $majelis
 */
class UjianLisanKelompok extends Model
{
    use HasPembuat;

    protected $table = 'ujian_lisan_kelompok';

    protected $fillable = ['ujian_event_id', 'jk', 'nama', 'urutan'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'jk' => JenisKelamin::class,
            'urutan' => 'integer',
        ];
    }

    /** @return BelongsTo<UjianEvent, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(UjianEvent::class, 'ujian_event_id')->withoutGlobalScopes();
    }

    /** @return HasMany<UjianEventPeserta, $this> */
    public function peserta(): HasMany
    {
        return $this->hasMany(UjianEventPeserta::class, 'lisan_kelompok_id')->orderBy('lisan_urutan');
    }

    /** @return HasMany<UjianLisanMajelis, $this> */
    public function majelis(): HasMany
    {
        return $this->hasMany(UjianLisanMajelis::class);
    }
}
