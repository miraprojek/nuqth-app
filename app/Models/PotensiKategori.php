<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Band/kategori per instrumen: persen ≤ `batas_atas` mendapat label ini.
 *
 * @property int $id
 * @property int $instrumen_id
 * @property string|null $dimensi_kode
 * @property float $batas_atas
 * @property string $label
 * @property string|null $warna
 */
class PotensiKategori extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'potensi_kategori';

    protected $fillable = ['instrumen_id', 'dimensi_kode', 'batas_atas', 'label', 'warna'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'instrumen_id' => 'integer',
            'batas_atas' => 'float',
        ];
    }
}
