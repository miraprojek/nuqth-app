<?php

namespace App\Models;

use App\Enums\StatusSuratPanggilan;
use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Surat panggilan wali (SPEC §6.7, §13.6 `bk_draf_surat_panggilan`). Terbit = bernomor + PDF tersimpan di disk privat.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $tahun_ajaran_id
 * @property int $santri_id
 * @property string|null $nomor
 * @property string $perihal
 * @property string $alasan
 * @property int|null $poin
 * @property Carbon $jadwal_panggil
 * @property string $tempat
 * @property StatusSuratPanggilan $status
 * @property bool $otomatis
 * @property string|null $pdf_path
 * @property Carbon|null $diterbitkan_pada
 * @property int|null $diterbitkan_oleh
 * @property Carbon|null $dikirim_pada
 * @property string|null $kehadiran_wali
 * @property string|null $hasil_pertemuan
 * @property string|null $alasan_batal
 * @property-read Santri $santri
 * @property-read Unit $unit
 * @property-read User|null $penerbit
 */
class SuratPanggilan extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'surat_panggilan';

    protected $fillable = [
        'unit_id', 'tahun_ajaran_id', 'santri_id', 'nomor', 'perihal', 'alasan', 'poin', 'jadwal_panggil', 'tempat', 'status',
        'otomatis', 'pdf_path', 'diterbitkan_pada', 'diterbitkan_oleh', 'dikirim_pada', 'kehadiran_wali', 'hasil_pertemuan', 'alasan_batal',
    ];

    protected function casts(): array
    {
        return [
            'status' => StatusSuratPanggilan::class,
            'otomatis' => 'boolean',
            'jadwal_panggil' => 'datetime',
            'diterbitkan_pada' => 'datetime',
            'dikirim_pada' => 'datetime',
        ];
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class)->withoutGlobalScopes(['unit', 'kelas']);
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return BelongsTo<User, $this> */
    public function penerbit(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diterbitkan_oleh');
    }
}
