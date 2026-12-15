<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Kategori/klasifikasi buku.
 *
 * @property int $id
 * @property string $kode
 * @property string $nama
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PerpustakaanKategori extends Model
{
    use HasPembuat;

    protected $table = 'perpustakaan_kategori';

    protected $fillable = ['kode', 'nama'];
}
