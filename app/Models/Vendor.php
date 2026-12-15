<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Vendor/pemasok (SPEC §6.11 Data Akun).
 *
 * @property int $id
 * @property string $kode
 * @property string $nama
 * @property string|null $kategori
 * @property string|null $kontak
 * @property string|null $telepon
 * @property string|null $alamat
 * @property string|null $npwp
 * @property bool $is_aktif
 */
class Vendor extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'vendor';

    protected $fillable = ['kode', 'nama', 'kategori', 'kontak', 'telepon', 'alamat', 'npwp', 'is_aktif'];

    protected function casts(): array
    {
        return ['is_aktif' => 'boolean'];
    }
}
