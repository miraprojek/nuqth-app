<?php

namespace App\Models;

use App\Enums\KehadiranUjian;
use App\Enums\StatusGiliran;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Giliran & nilai akhir satu peserta di satu majelis lisan (Tahap 12C-2).
 *
 * @property int $id
 * @property int $ujian_lisan_majelis_id
 * @property int $ujian_event_peserta_id
 * @property int $nomor
 * @property int $posisi
 * @property Carbon|null $jam_rencana
 * @property StatusGiliran $status
 * @property Carbon|null $dipanggil_pada
 * @property Carbon|null $mulai_pada
 * @property Carbon|null $selesai_pada
 * @property KehadiranUjian|null $kehadiran
 * @property string|null $koreksi_ketua
 * @property string|null $alasan_koreksi
 * @property string|null $nilai_skala
 * @property string|null $nilai
 * @property string|null $catatan
 * @property Carbon|null $dikirim_ke_nilai_pada
 * @property-read UjianLisanMajelis $majelis
 * @property-read UjianEventPeserta $peserta
 * @property-read Collection<int, UjianLisanNilai> $nilaiAspek
 */
class UjianLisanGiliran extends Model
{
    use HasPembuat;

    protected $table = 'ujian_lisan_giliran';

    protected $fillable = ['ujian_lisan_majelis_id', 'ujian_event_peserta_id', 'nomor', 'posisi', 'jam_rencana', 'status', 'dipanggil_pada', 'mulai_pada', 'selesai_pada', 'kehadiran', 'koreksi_ketua', 'alasan_koreksi', 'nilai_skala', 'nilai', 'catatan', 'dikirim_ke_nilai_pada'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'nomor' => 'integer',
            'posisi' => 'integer',
            'jam_rencana' => 'datetime',
            'status' => StatusGiliran::class,
            'dipanggil_pada' => 'datetime',
            'mulai_pada' => 'datetime',
            'selesai_pada' => 'datetime',
            'kehadiran' => KehadiranUjian::class,
            'koreksi_ketua' => 'decimal:1',
            'nilai_skala' => 'decimal:1',
            'nilai' => 'decimal:2',
            'dikirim_ke_nilai_pada' => 'datetime',
        ];
    }

    /** @return BelongsTo<UjianLisanMajelis, $this> */
    public function majelis(): BelongsTo
    {
        return $this->belongsTo(UjianLisanMajelis::class, 'ujian_lisan_majelis_id');
    }

    /** @return BelongsTo<UjianEventPeserta, $this> */
    public function peserta(): BelongsTo
    {
        return $this->belongsTo(UjianEventPeserta::class, 'ujian_event_peserta_id');
    }

    /** @return HasMany<UjianLisanNilai, $this> */
    public function nilaiAspek(): HasMany
    {
        return $this->hasMany(UjianLisanNilai::class);
    }
}
