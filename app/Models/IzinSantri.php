<?php

namespace App\Models;

use App\Enums\JenisIzinSantri;
use App\Enums\StatusIzinSantri;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Surat izin keluar/masuk santri (SPEC §6.4 Izin Keluar/Masuk, §7.3).
 *
 * @property int $id
 * @property string|null $nomor
 * @property int $unit_id
 * @property int $santri_id
 * @property JenisIzinSantri $jenis
 * @property string $keperluan
 * @property string|null $tujuan
 * @property string|null $penjemput
 * @property Carbon $mulai
 * @property Carbon $rencana_kembali
 * @property Carbon|null $aktual_keluar
 * @property Carbon|null $aktual_kembali
 * @property StatusIzinSantri $status
 * @property int|null $diajukan_oleh
 * @property int|null $diputuskan_oleh
 * @property Carbon|null $diputuskan_pada
 * @property string|null $alasan_tolak
 * @property int|null $petugas_keluar_id
 * @property int|null $petugas_kembali_id
 * @property string|null $lat_keluar
 * @property string|null $lng_keluar
 * @property string|null $lat_kembali
 * @property string|null $lng_kembali
 * @property-read Santri $santri
 * @property-read Unit $unit
 * @property-read User|null $pemutus
 * @property-read User|null $petugasKeluar
 * @property-read User|null $petugasKembali
 */
class IzinSantri extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'izin_santri';

    public const KOLOM = ['unit_id', 'santri_id', 'jenis', 'keperluan', 'tujuan', 'penjemput', 'mulai', 'rencana_kembali'];

    protected $fillable = [
        ...self::KOLOM, 'nomor', 'aktual_keluar', 'aktual_kembali', 'status', 'diajukan_oleh', 'diputuskan_oleh',
        'diputuskan_pada', 'alasan_tolak', 'petugas_keluar_id', 'petugas_kembali_id', 'lat_keluar', 'lng_keluar',
        'lat_kembali', 'lng_kembali',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'jenis' => JenisIzinSantri::class,
            'status' => StatusIzinSantri::class,
            'mulai' => 'datetime',
            'rencana_kembali' => 'datetime',
            'aktual_keluar' => 'datetime',
            'aktual_kembali' => 'datetime',
            'diputuskan_pada' => 'datetime',
        ];
    }

    /** Batas kembali setelah toleransi (pengaturan `absensi.toleransi_kembali_menit`). */
    public function batasKembali(): Carbon
    {
        return $this->rencana_kembali->copy()->addMinutes((int) pengaturan('absensi.toleransi_kembali_menit', 15));
    }

    /** Terlambat kembali: masih di luar melewati batas, atau kembali setelah batas. */
    public function isTerlambat(?Carbon $sekarang = null): bool
    {
        $sekarang ??= now();

        return match ($this->status) {
            StatusIzinSantri::Keluar => $sekarang->greaterThan($this->batasKembali()),
            StatusIzinSantri::Kembali => $this->aktual_kembali !== null && $this->aktual_kembali->greaterThan($this->batasKembali()),
            default => false,
        };
    }

    /** Lama keterlambatan dalam menit (0 bila tidak terlambat). */
    public function menitTerlambat(?Carbon $sekarang = null): int
    {
        if (! $this->isTerlambat($sekarang)) {
            return 0;
        }

        $akhir = $this->status === StatusIzinSantri::Kembali ? $this->aktual_kembali : ($sekarang ?? now());

        return (int) $this->rencana_kembali->diffInMinutes($akhir);
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScope('kelas');
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return BelongsTo<User, $this> */
    public function pemutus(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diputuskan_oleh');
    }

    /** @return BelongsTo<User, $this> */
    public function petugasKeluar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'petugas_keluar_id');
    }

    /** @return BelongsTo<User, $this> */
    public function petugasKembali(): BelongsTo
    {
        return $this->belongsTo(User::class, 'petugas_kembali_id');
    }
}
