<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Majelis lisan = pos × tanggal × sesi × kelompok, hasil rotasi Latin square (Tahap 12C-2, D-154). Indeks unik menjamin tidak ada bentrok.
 *
 * @property int $id
 * @property int $ujian_event_id
 * @property int $ujian_lisan_pos_id
 * @property int $ujian_lisan_kelompok_id
 * @property Carbon $tanggal
 * @property int $sesi_ke
 * @property Carbon $mulai
 * @property Carbon $selesai
 * @property Carbon|null $final_pada
 * @property int|null $final_oleh
 * @property-read UjianEvent $event
 * @property-read UjianLisanPos $pos
 * @property-read UjianLisanKelompok $kelompok
 * @property-read Collection<int, UjianLisanGiliran> $giliran
 */
class UjianLisanMajelis extends Model
{
    use HasPembuat;

    protected $table = 'ujian_lisan_majelis';

    protected $fillable = ['ujian_event_id', 'ujian_lisan_pos_id', 'ujian_lisan_kelompok_id', 'tanggal', 'sesi_ke', 'mulai', 'selesai', 'final_pada', 'final_oleh'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'sesi_ke' => 'integer',
            'mulai' => 'datetime',
            'selesai' => 'datetime',
            'final_pada' => 'datetime',
        ];
    }

    /** @return BelongsTo<UjianEvent, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(UjianEvent::class, 'ujian_event_id')->withoutGlobalScopes();
    }

    /** @return BelongsTo<UjianLisanPos, $this> */
    public function pos(): BelongsTo
    {
        return $this->belongsTo(UjianLisanPos::class, 'ujian_lisan_pos_id');
    }

    /** @return BelongsTo<UjianLisanKelompok, $this> */
    public function kelompok(): BelongsTo
    {
        return $this->belongsTo(UjianLisanKelompok::class, 'ujian_lisan_kelompok_id');
    }

    /** @return HasMany<UjianLisanGiliran, $this> */
    public function giliran(): HasMany
    {
        return $this->hasMany(UjianLisanGiliran::class)->orderBy('posisi');
    }
}
