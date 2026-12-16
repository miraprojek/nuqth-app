<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Nilai satu komponen tes seorang pendaftar.
 *
 * @property int $id
 * @property int $spmb_pendaftar_id
 * @property int $spmb_komponen_tes_id
 * @property float $nilai
 * @property string|null $catatan
 * @property int|null $dicatat_oleh
 */
class SpmbNilai extends Model
{
    protected $table = 'spmb_nilai';

    protected $fillable = ['spmb_pendaftar_id', 'spmb_komponen_tes_id', 'nilai', 'catatan', 'dicatat_oleh'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['nilai' => 'float'];
    }
}
