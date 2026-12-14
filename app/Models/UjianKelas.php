<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kelas peserta ujian; mapel_kelas dipakai saat nilai ujian dikirim ke komponen nilai.
 *
 * @property int $id
 * @property int $ujian_id
 * @property int $kelas_id
 * @property int|null $mapel_kelas_id
 * @property-read Kelas $kelasModel
 * @property-read MapelKelas|null $mapelKelas
 */
class UjianKelas extends Model
{
    protected $table = 'ujian_kelas';

    protected $fillable = ['ujian_id', 'kelas_id', 'mapel_kelas_id'];

    /** @return BelongsTo<Kelas, $this> */
    public function kelasModel(): BelongsTo
    {
        return $this->belongsTo(Kelas::class, 'kelas_id')->withoutGlobalScopes()->withTrashed();
    }

    /** @return BelongsTo<MapelKelas, $this> */
    public function mapelKelas(): BelongsTo
    {
        return $this->belongsTo(MapelKelas::class)->withoutGlobalScopes();
    }
}
