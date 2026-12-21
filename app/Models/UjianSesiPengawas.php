<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Pengawas ujian tulis per sesi; `ujian_ruang_sesi_id` kosong = cadangan (Tahap 12C-2). Pengawas CBT tetap di `ujian_pengawas`.
 *
 * @property int $id
 * @property int $ujian_event_id
 * @property Carbon $tanggal
 * @property int $sesi_ke
 * @property int|null $ujian_ruang_sesi_id
 * @property int $pegawai_id
 * @property string $status
 * @property bool $dikunci
 * @property Carbon|null $hadir_pada
 * @property int|null $menggantikan_id
 * @property string|null $alasan
 * @property-read UjianEvent $event
 * @property-read UjianRuangSesi|null $ruangSesi
 * @property-read Pegawai $pegawai
 */
class UjianSesiPengawas extends Model
{
    use HasPembuat;

    protected $table = 'ujian_sesi_pengawas';

    protected $fillable = ['ujian_event_id', 'tanggal', 'sesi_ke', 'ujian_ruang_sesi_id', 'pegawai_id', 'status', 'dikunci', 'hadir_pada', 'menggantikan_id', 'alasan'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'sesi_ke' => 'integer',
            'dikunci' => 'boolean',
            'hadir_pada' => 'datetime',
        ];
    }

    /** @return BelongsTo<UjianEvent, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(UjianEvent::class, 'ujian_event_id')->withoutGlobalScopes();
    }

    /** @return BelongsTo<UjianRuangSesi, $this> */
    public function ruangSesi(): BelongsTo
    {
        return $this->belongsTo(UjianRuangSesi::class, 'ujian_ruang_sesi_id');
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class)->withoutGlobalScopes()->withTrashed();
    }
}
