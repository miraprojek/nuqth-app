<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Jalur pendaftaran SPMB (reguler, tahfidz, prestasi, …) beserta berkas wajibnya.
 *
 * @property int $id
 * @property string $kode
 * @property string $nama
 * @property string|null $deskripsi
 * @property list<string>|null $dokumen_wajib
 * @property bool $is_aktif
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class SpmbJalur extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'spmb_jalur';

    /** Jenis berkas yang dapat diminta jalur (kunci → label). */
    public const DOKUMEN = [
        'akta' => 'Akta kelahiran',
        'kk' => 'Kartu keluarga',
        'foto' => 'Pas foto 3×4',
        'rapor' => 'Rapor semester terakhir',
        'ijazah' => 'Ijazah / SKL',
        'sertifikat' => 'Sertifikat tahfidz / prestasi',
        'sktm' => 'Surat keterangan tidak mampu',
    ];

    protected $fillable = ['kode', 'nama', 'deskripsi', 'dokumen_wajib', 'is_aktif'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['dokumen_wajib' => 'array', 'is_aktif' => 'boolean'];
    }

    /** @return array<string, string> berkas wajib jalur ini (kunci → label) */
    public function dokumen(): array
    {
        return array_intersect_key(self::DOKUMEN, array_flip($this->dokumen_wajib ?? []));
    }
}
