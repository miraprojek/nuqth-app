<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Komponen tes SPMB berbobot (persen) per gelombang, mis. tulis 40, Al-Qur'an 40, wawancara 20.
 *
 * @property int $id
 * @property int $spmb_gelombang_id
 * @property string $kode
 * @property string $nama
 * @property int $bobot
 * @property int|null $nilai_minimal
 * @property int $urutan
 */
class SpmbKomponenTes extends Model
{
    protected $table = 'spmb_komponen_tes';

    protected $fillable = ['spmb_gelombang_id', 'kode', 'nama', 'bobot', 'nilai_minimal', 'urutan'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['bobot' => 'integer', 'nilai_minimal' => 'integer', 'urutan' => 'integer'];
    }
}
