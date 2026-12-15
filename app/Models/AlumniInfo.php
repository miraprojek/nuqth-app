<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Info lowongan/beasiswa/kegiatan untuk alumni.
 *
 * @property int $id
 * @property string $jenis
 * @property string $judul
 * @property string $isi
 * @property string|null $tautan
 * @property Carbon|null $batas_waktu
 * @property bool $terbit
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class AlumniInfo extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'alumni_info';

    protected $fillable = ['jenis', 'judul', 'isi', 'tautan', 'batas_waktu', 'terbit'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['batas_waktu' => 'date', 'terbit' => 'boolean'];
    }
}
