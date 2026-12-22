<?php

namespace App\Models;

use App\Enums\KehadiranUjian;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Kehadiran, jawaban PG, nilai, dan ujian susulan satu peserta pada satu jadwal tulis (Tahap 12C-2).
 *
 * @property int $id
 * @property int $ujian_tulis_jadwal_id
 * @property int $ujian_event_peserta_id
 * @property KehadiranUjian|null $kehadiran
 * @property Carbon|null $hadir_pada
 * @property string|null $cara_hadir
 * @property string|null $klien_uuid
 * @property array<int|string, string>|null $jawaban_json
 * @property string|null $nilai
 * @property string|null $catatan
 * @property Carbon|null $dikirim_ke_nilai_pada
 * @property string|null $susulan_status
 * @property Carbon|null $susulan_mulai
 * @property Carbon|null $susulan_selesai
 * @property int|null $susulan_ruang_id
 * @property int|null $susulan_pegawai_id
 * @property-read UjianTulisJadwal $jadwal
 * @property-read UjianEventPeserta $peserta
 * @property-read Ruang|null $susulanRuang
 * @property-read Pegawai|null $susulanPegawai
 */
class UjianTulisHasil extends Model
{
    use HasPembuat;

    protected $table = 'ujian_tulis_hasil';

    protected $fillable = ['ujian_tulis_jadwal_id', 'ujian_event_peserta_id', 'kehadiran', 'hadir_pada', 'cara_hadir', 'klien_uuid', 'jawaban_json', 'nilai', 'catatan', 'dikirim_ke_nilai_pada', 'susulan_status', 'susulan_mulai', 'susulan_selesai', 'susulan_ruang_id', 'susulan_pegawai_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kehadiran' => KehadiranUjian::class,
            'hadir_pada' => 'datetime',
            'jawaban_json' => 'array',
            'nilai' => 'decimal:2',
            'dikirim_ke_nilai_pada' => 'datetime',
            'susulan_mulai' => 'datetime',
            'susulan_selesai' => 'datetime',
        ];
    }

    /** @return BelongsTo<UjianTulisJadwal, $this> */
    public function jadwal(): BelongsTo
    {
        return $this->belongsTo(UjianTulisJadwal::class, 'ujian_tulis_jadwal_id');
    }

    /** @return BelongsTo<UjianEventPeserta, $this> */
    public function peserta(): BelongsTo
    {
        return $this->belongsTo(UjianEventPeserta::class, 'ujian_event_peserta_id');
    }

    /** @return BelongsTo<Ruang, $this> */
    public function susulanRuang(): BelongsTo
    {
        return $this->belongsTo(Ruang::class, 'susulan_ruang_id')->withoutGlobalScopes()->withTrashed();
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function susulanPegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class, 'susulan_pegawai_id')->withoutGlobalScopes()->withTrashed();
    }
}
