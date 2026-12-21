<?php

namespace App\Models;

use App\Enums\StatusKelayakan;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Identitas peserta event ujian (Tahap 12C-1, D-144): nomor peserta, QR, ruang/kursi, dan kelayakan.
 * Satu kartu untuk CBT, Tulis, dan Lisan. Sesi pengerjaan CBT tetap di `ujian_peserta`.
 *
 * @property int $id
 * @property int $ujian_event_id
 * @property int $santri_id
 * @property int $kelas_id
 * @property string $no_peserta
 * @property string $qr_acak
 * @property string $kode_akses
 * @property int|null $ruang_id
 * @property int|null $kursi
 * @property StatusKelayakan $status_kelayakan
 * @property string|null $alasan_kelayakan
 * @property int|null $diputuskan_oleh
 * @property Carbon|null $diputuskan_pada
 * @property int|null $lisan_kelompok_id
 * @property int|null $lisan_urutan
 * @property-read UjianEvent $event
 * @property-read Santri $santri
 * @property-read Kelas $kelas
 * @property-read Ruang|null $ruang
 */
class UjianEventPeserta extends Model
{
    use HasPembuat;

    protected $table = 'ujian_event_peserta';

    protected $fillable = [
        'ujian_event_id', 'santri_id', 'kelas_id', 'no_peserta', 'qr_acak', 'kode_akses', 'ruang_id', 'kursi',
        'status_kelayakan', 'alasan_kelayakan', 'diputuskan_oleh', 'diputuskan_pada', 'lisan_kelompok_id', 'lisan_urutan',
    ];

    protected $hidden = ['kode_akses', 'qr_acak'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kode_akses' => 'encrypted', 'kursi' => 'integer', 'status_kelayakan' => StatusKelayakan::class, 'diputuskan_pada' => 'datetime', 'lisan_urutan' => 'integer'];
    }

    /** @return BelongsTo<UjianEvent, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(UjianEvent::class, 'ujian_event_id')->withoutGlobalScopes();
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes()->withTrashed();
    }

    /** @return BelongsTo<Kelas, $this> */
    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class)->withoutGlobalScopes()->withTrashed();
    }

    /** @return BelongsTo<Ruang, $this> */
    public function ruang(): BelongsTo
    {
        return $this->belongsTo(Ruang::class)->withoutGlobalScopes()->withTrashed();
    }
}
