<?php

namespace App\Models;

use App\Enums\JalurEvent;
use App\Enums\ModaUjian;
use App\Enums\Semester;
use App\Enums\StatusEvent;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Event ujian (Tahap 12C-1, D-144): induk jadwal CBT, ujian tulis, dan ujian lisan. `pengaturan` = ruang ekstensi 12C-2.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $tahun_ajaran_id
 * @property Semester $semester
 * @property string $jenis_ujian
 * @property string $nama
 * @property ModaUjian $moda_utama
 * @property JalurEvent $jalur
 * @property string $pola_no_peserta
 * @property bool $pisah_jk
 * @property bool $termasuk_minggu
 * @property Carbon $tanggal_mulai
 * @property Carbon $tanggal_selesai
 * @property StatusEvent $status
 * @property array<string, mixed>|null $pengaturan
 * @property int|null $disalin_dari_id
 * @property string|null $layar_token
 * @property-read Unit $unit
 * @property-read TahunAjaran $tahunAjaran
 * @property-read UjianJenis $jenis
 * @property-read Collection<int, Kelas> $kelas
 * @property-read Collection<int, UjianRuangEvent> $ruang
 * @property-read Collection<int, UjianEventPeserta> $peserta
 */
class UjianEvent extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'ujian_event';

    public const POLA_BAWAAN = '{JENIS}{TA}{SMT}-{URUT:4}';

    protected $fillable = [
        'unit_id', 'tahun_ajaran_id', 'semester', 'jenis_ujian', 'nama', 'moda_utama', 'jalur', 'pola_no_peserta',
        'pisah_jk', 'termasuk_minggu', 'tanggal_mulai', 'tanggal_selesai', 'status', 'pengaturan', 'disalin_dari_id', 'layar_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'semester' => Semester::class,
            'moda_utama' => ModaUjian::class,
            'jalur' => JalurEvent::class,
            'status' => StatusEvent::class,
            'pisah_jk' => 'boolean',
            'termasuk_minggu' => 'boolean',
            'tanggal_mulai' => 'date',
            'tanggal_selesai' => 'date',
            'pengaturan' => 'array',
        ];
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<TahunAjaran, $this> */
    public function tahunAjaran(): BelongsTo
    {
        return $this->belongsTo(TahunAjaran::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<UjianJenis, $this> */
    public function jenis(): BelongsTo
    {
        return $this->belongsTo(UjianJenis::class, 'jenis_ujian', 'kode');
    }

    /** @return BelongsToMany<Kelas, $this> */
    public function kelas(): BelongsToMany
    {
        return $this->belongsToMany(Kelas::class, 'ujian_event_kelas')->withoutGlobalScopes();
    }

    /** @return HasMany<UjianRuangEvent, $this> */
    public function ruang(): HasMany
    {
        return $this->hasMany(UjianRuangEvent::class)->orderBy('urutan')->orderBy('id');
    }

    /** @return HasMany<Ujian, $this> Jadwal CBT event ini */
    public function jadwalCbt(): HasMany
    {
        return $this->hasMany(Ujian::class)->withoutGlobalScopes()->whereNull('deleted_at')->orderBy('mulai');
    }

    /** @return HasMany<UjianEventPeserta, $this> */
    public function peserta(): HasMany
    {
        return $this->hasMany(UjianEventPeserta::class);
    }

    /** @return HasMany<UjianTulisJadwal, $this> Jadwal ujian tulis (Tahap 12C-2) */
    public function jadwalTulis(): HasMany
    {
        return $this->hasMany(UjianTulisJadwal::class)->orderBy('mulai')->orderBy('tingkat');
    }

    /** @return HasMany<UjianLisanPos, $this> */
    public function posLisan(): HasMany
    {
        return $this->hasMany(UjianLisanPos::class)->orderBy('urutan')->orderBy('kode');
    }

    /**
     * Satu bagian `pengaturan` (tulis|lisan|gabung|honor|rab_lain) dengan nilai bawaan.
     *
     * @param  array<string, mixed>  $bawaan
     * @return array<string, mixed>
     */
    public function atur(string $bagian, array $bawaan = []): array
    {
        $isi = $this->pengaturan[$bagian] ?? [];

        return array_replace($bawaan, is_array($isi) ? $isi : []);
    }
}
