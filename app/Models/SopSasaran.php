<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Divisi atau jabatan yang wajib membaca SOP; tanpa baris berarti semua pegawai dalam unit SOP (Tahap 12G-1, D-222).
 *
 * @property int $id
 * @property int $sop_id
 * @property int|null $divisi_id
 * @property int|null $struktur_organisasi_id
 */
class SopSasaran extends Model
{
    public $timestamps = false;

    protected $table = 'sop_sasaran';

    protected $fillable = ['sop_id', 'divisi_id', 'struktur_organisasi_id'];

    /** @return BelongsTo<Divisi, $this> */
    public function divisi(): BelongsTo
    {
        return $this->belongsTo(Divisi::class)->withoutGlobalScope('unit')->withTrashed();
    }

    /** @return BelongsTo<StrukturOrganisasi, $this> */
    public function jabatan(): BelongsTo
    {
        return $this->belongsTo(StrukturOrganisasi::class, 'struktur_organisasi_id')->withoutGlobalScope('unit')->withTrashed();
    }
}
