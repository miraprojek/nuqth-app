<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Satuan hari-H: satu ruang pada satu sesi (Tahap 12C-2, D-149). Pengawas, presensi, amplop, berita acara, dan insiden menempel di sini.
 *
 * @property int $id
 * @property int $ujian_event_id
 * @property Carbon $tanggal
 * @property int $sesi_ke
 * @property int $ruang_id
 * @property Carbon $mulai
 * @property Carbon $selesai
 * @property array<string, mixed>|null $berita_acara
 * @property string|null $ttd_path
 * @property Carbon|null $ba_final_pada
 * @property int|null $ba_final_oleh
 * @property-read UjianEvent $event
 * @property-read Ruang $ruang
 * @property-read Collection<int, UjianSesiPengawas> $pengawas
 * @property-read Collection<int, UjianAmplop> $amplop
 * @property-read Collection<int, UjianInsiden> $insiden
 */
class UjianRuangSesi extends Model
{
    use HasPembuat;

    protected $table = 'ujian_ruang_sesi';

    protected $fillable = ['ujian_event_id', 'tanggal', 'sesi_ke', 'ruang_id', 'mulai', 'selesai', 'berita_acara', 'ttd_path', 'ba_final_pada', 'ba_final_oleh'];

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
            'berita_acara' => 'array',
            'ba_final_pada' => 'datetime',
        ];
    }

    /** @return BelongsTo<UjianEvent, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(UjianEvent::class, 'ujian_event_id')->withoutGlobalScopes();
    }

    /** @return BelongsTo<Ruang, $this> */
    public function ruang(): BelongsTo
    {
        return $this->belongsTo(Ruang::class)->withoutGlobalScopes()->withTrashed();
    }

    /** @return HasMany<UjianSesiPengawas, $this> */
    public function pengawas(): HasMany
    {
        return $this->hasMany(UjianSesiPengawas::class);
    }

    /** @return HasMany<UjianAmplop, $this> */
    public function amplop(): HasMany
    {
        return $this->hasMany(UjianAmplop::class);
    }

    /** @return HasMany<UjianInsiden, $this> */
    public function insiden(): HasMany
    {
        return $this->hasMany(UjianInsiden::class);
    }
}
