<?php

namespace App\Models;

use App\Enums\KejadianAmplop;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Amplop naskah satu jadwal untuk satu ruang-sesi; `posisi` = kejadian terakhir di log (Tahap 12C-2).
 *
 * @property int $id
 * @property int $ujian_tulis_jadwal_id
 * @property int $ujian_ruang_sesi_id
 * @property string $kode
 * @property int $jumlah_naskah
 * @property int $jumlah_ljk
 * @property KejadianAmplop $posisi
 * @property-read UjianTulisJadwal $jadwal
 * @property-read UjianRuangSesi $ruangSesi
 * @property-read Collection<int, UjianAmplopLog> $log
 */
class UjianAmplop extends Model
{
    use HasPembuat;

    protected $table = 'ujian_amplop';

    protected $fillable = ['ujian_tulis_jadwal_id', 'ujian_ruang_sesi_id', 'kode', 'jumlah_naskah', 'jumlah_ljk', 'posisi'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'jumlah_naskah' => 'integer',
            'jumlah_ljk' => 'integer',
            'posisi' => KejadianAmplop::class,
        ];
    }

    /** @return BelongsTo<UjianTulisJadwal, $this> */
    public function jadwal(): BelongsTo
    {
        return $this->belongsTo(UjianTulisJadwal::class, 'ujian_tulis_jadwal_id');
    }

    /** @return BelongsTo<UjianRuangSesi, $this> */
    public function ruangSesi(): BelongsTo
    {
        return $this->belongsTo(UjianRuangSesi::class, 'ujian_ruang_sesi_id');
    }

    /** @return HasMany<UjianAmplopLog, $this> */
    public function log(): HasMany
    {
        return $this->hasMany(UjianAmplopLog::class)->orderBy('id');
    }
}
