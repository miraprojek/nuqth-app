<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Komponen Ujian Praktik kelas akhir per unit (D-187), mis. Amaliyatut Tadris. Tidak dihapus, cukup dinonaktifkan.
 *
 * @property int $id
 * @property int $unit_id
 * @property string $kode
 * @property string $nama_id
 * @property string|null $nama_ar
 * @property string|null $nama_en
 * @property int $kkm
 * @property int $urutan
 * @property bool $aktif
 * @property bool $wajib_lulus
 * @property bool $masuk_kumulatif
 */
class KomponenUjianPraktik extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'komponen_ujian_praktik';

    public const KOLOM = ['kode', 'nama_id', 'nama_ar', 'nama_en', 'kkm', 'urutan', 'aktif', 'wajib_lulus', 'masuk_kumulatif'];

    protected $fillable = ['unit_id', ...self::KOLOM];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['kkm' => 'integer', 'urutan' => 'integer', 'aktif' => 'boolean', 'wajib_lulus' => 'boolean', 'masuk_kumulatif' => 'boolean'];
    }
}
