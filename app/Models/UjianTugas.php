<?php

namespace App\Models;

use App\Enums\JenisKelamin;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tugas lain di event ujian beserta kebutuhan orang per hari (Tahap 12C-2, D-156).
 *
 * @property int $id
 * @property int $ujian_event_id
 * @property string $nama
 * @property string|null $keterangan
 * @property array<string, int> $kebutuhan
 * @property JenisKelamin|null $jk
 * @property bool $boleh_rangkap
 * @property int $urutan
 * @property-read UjianEvent $event
 * @property-read Collection<int, UjianTugasPetugas> $petugas
 */
class UjianTugas extends Model
{
    use HasPembuat;

    protected $table = 'ujian_tugas';

    protected $fillable = ['ujian_event_id', 'nama', 'keterangan', 'kebutuhan', 'jk', 'boleh_rangkap', 'urutan'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kebutuhan' => 'array',
            'jk' => JenisKelamin::class,
            'boleh_rangkap' => 'boolean',
            'urutan' => 'integer',
        ];
    }

    /** @return BelongsTo<UjianEvent, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(UjianEvent::class, 'ujian_event_id')->withoutGlobalScopes();
    }

    /** @return HasMany<UjianTugasPetugas, $this> */
    public function petugas(): HasMany
    {
        return $this->hasMany(UjianTugasPetugas::class);
    }
}
