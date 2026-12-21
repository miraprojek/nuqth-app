<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Jadwal ujian tulis: satu mapel × tingkat pada satu tanggal & sesi (Tahap 12C-2, D-149). `dikunci` = tidak digeser penyusun otomatis.
 *
 * @property int $id
 * @property int $ujian_event_id
 * @property int $mapel_id
 * @property int $tingkat
 * @property Carbon $tanggal
 * @property int $sesi_ke
 * @property Carbon $mulai
 * @property Carbon $selesai
 * @property bool $dikunci
 * @property int|null $korektor_id
 * @property Carbon|null $tenggat_koreksi
 * @property int $jumlah_dikoreksi
 * @property Carbon|null $nilai_dikunci_pada
 * @property int|null $nilai_dikunci_oleh
 * @property array<string, mixed>|null $analisis_json
 * @property Carbon|null $analisis_pada
 * @property-read UjianEvent $event
 * @property-read Mapel $mapel
 * @property-read Pegawai|null $korektor
 * @property-read Collection<int, UjianTulisJadwalKelas> $kelas
 * @property-read Collection<int, UjianTulisHasil> $hasil
 * @property-read Collection<int, UjianAmplop> $amplop
 * @property-read UjianNaskah|null $naskah
 */
class UjianTulisJadwal extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'ujian_tulis_jadwal';

    protected $fillable = ['ujian_event_id', 'mapel_id', 'tingkat', 'tanggal', 'sesi_ke', 'mulai', 'selesai', 'dikunci', 'korektor_id', 'tenggat_koreksi', 'jumlah_dikoreksi', 'nilai_dikunci_pada', 'nilai_dikunci_oleh', 'analisis_json', 'analisis_pada'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tingkat' => 'integer',
            'tanggal' => 'date',
            'sesi_ke' => 'integer',
            'mulai' => 'datetime',
            'selesai' => 'datetime',
            'dikunci' => 'boolean',
            'tenggat_koreksi' => 'date',
            'jumlah_dikoreksi' => 'integer',
            'nilai_dikunci_pada' => 'datetime',
            'analisis_json' => 'array',
            'analisis_pada' => 'datetime',
        ];
    }

    /** @return BelongsTo<UjianEvent, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(UjianEvent::class, 'ujian_event_id')->withoutGlobalScopes();
    }

    /** @return BelongsTo<Mapel, $this> */
    public function mapel(): BelongsTo
    {
        return $this->belongsTo(Mapel::class)->withoutGlobalScopes()->withTrashed();
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function korektor(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'korektor_id')->withoutGlobalScopes()->withTrashed();
    }

    /** @return HasMany<UjianTulisJadwalKelas, $this> */
    public function kelas(): HasMany
    {
        return $this->hasMany(UjianTulisJadwalKelas::class);
    }

    /** @return HasMany<UjianTulisHasil, $this> */
    public function hasil(): HasMany
    {
        return $this->hasMany(UjianTulisHasil::class);
    }

    /** @return HasMany<UjianAmplop, $this> */
    public function amplop(): HasMany
    {
        return $this->hasMany(UjianAmplop::class);
    }

    /** @return HasOne<UjianNaskah, $this> */
    public function naskah(): HasOne
    {
        return $this->hasOne(UjianNaskah::class);
    }
}
