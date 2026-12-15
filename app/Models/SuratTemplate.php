<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Templat surat keluar (kode dipakai pada nomor surat).
 *
 * @property int $id
 * @property string $kode
 * @property string $nama
 * @property string $jenis
 * @property string|null $perihal
 * @property string $isi
 * @property bool $aktif
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class SuratTemplate extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'surat_template';

    protected $fillable = ['kode', 'nama', 'jenis', 'perihal', 'isi', 'aktif'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['aktif' => 'boolean'];
    }
}
