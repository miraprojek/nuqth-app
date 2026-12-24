<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * PIN belanja pegawai untuk membayar dengan Saldo Pegawai (D-217); hanya hash yang disimpan.
 *
 * @property int $id
 * @property int $pegawai_id
 * @property string|null $pin_hash
 * @property int $pin_gagal
 * @property Carbon|null $pin_terkunci_hingga
 * @property Carbon|null $pin_diubah_at
 * @property int|null $pin_diubah_oleh
 */
class PegawaiBelanja extends Model
{
    use HasPembuat;

    protected $table = 'pegawai_belanja';

    protected $fillable = ['pegawai_id'];

    protected $hidden = ['pin_hash'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['pin_gagal' => 'integer', 'pin_terkunci_hingga' => 'datetime', 'pin_diubah_at' => 'datetime'];
    }
}
