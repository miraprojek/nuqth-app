<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Pernyataan pegawai sudah membaca dan memahami satu versi SOP (Tahap 12G-1, D-222).
 *
 * @property int $id
 * @property int $sop_versi_id
 * @property int $pegawai_id
 * @property Carbon $dikonfirmasi_at
 */
class SopKonfirmasi extends Model
{
    public $timestamps = false;

    protected $table = 'sop_konfirmasi';

    protected $fillable = ['sop_versi_id', 'pegawai_id', 'dikonfirmasi_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['dikonfirmasi_at' => 'datetime'];
    }

    /** @return BelongsTo<SopVersi, $this> */
    public function versi(): BelongsTo
    {
        return $this->belongsTo(SopVersi::class, 'sop_versi_id');
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class)->withoutGlobalScope('unit')->withTrashed();
    }
}
