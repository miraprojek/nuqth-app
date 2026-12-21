<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Penugasan pengawas CBT per jadwal; `ruang_id` kosong = semua ruang.
 *
 * @property int $id
 * @property int $ujian_id
 * @property int|null $ruang_id
 * @property int $pegawai_id
 * @property-read Ujian $ujian
 * @property-read Ruang|null $ruang
 * @property-read Pegawai $pegawai
 */
class UjianPengawas extends Model
{
    protected $table = 'ujian_pengawas';

    protected $fillable = ['ujian_id', 'ruang_id', 'pegawai_id', 'created_by'];

    /** @return BelongsTo<Ujian, $this> */
    public function ujian(): BelongsTo
    {
        return $this->belongsTo(Ujian::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<Ruang, $this> */
    public function ruang(): BelongsTo
    {
        return $this->belongsTo(Ruang::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class)->withoutGlobalScopes();
    }
}
