<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Rombel peserta satu jadwal tulis; `mapel_kelas_id` menjamin mapel sejalur dengan rombelnya (12B).
 *
 * @property int $ujian_tulis_jadwal_id
 * @property int $kelas_id
 * @property int $mapel_kelas_id
 * @property-read UjianTulisJadwal $jadwal
 * @property-read Kelas $kelasModel
 * @property-read MapelKelas $mapelKelas
 */
class UjianTulisJadwalKelas extends Model
{
    protected $table = 'ujian_tulis_jadwal_kelas';

    protected $fillable = ['ujian_tulis_jadwal_id', 'kelas_id', 'mapel_kelas_id'];

    /** @return BelongsTo<UjianTulisJadwal, $this> */
    public function jadwal(): BelongsTo
    {
        return $this->belongsTo(UjianTulisJadwal::class, 'ujian_tulis_jadwal_id');
    }

    /** @return BelongsTo<Kelas, $this> */
    public function kelasModel(): BelongsTo
    {
        return $this->belongsTo(Kelas::class, 'kelas_id')->withoutGlobalScopes()->withTrashed();
    }

    /** @return BelongsTo<MapelKelas, $this> */
    public function mapelKelas(): BelongsTo
    {
        return $this->belongsTo(MapelKelas::class, 'mapel_kelas_id')->withoutGlobalScopes();
    }

    public $timestamps = false;

    public $incrementing = false;
}
