<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Perangkat/akun WhatsApp pengirim: peran broadcast|otp, urutan 1 = utama, 2+ = cadangan (D-094). API key terenkripsi.
 *
 * @property int $id
 * @property string $nama
 * @property string $peran
 * @property string $driver
 * @property string|null $url
 * @property string|null $api_key
 * @property string|null $nomor
 * @property int $urutan
 * @property int $batas_per_menit
 * @property bool $aktif
 * @property string|null $status_terakhir
 * @property Carbon|null $diperiksa_pada
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class WaDevice extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'wa_devices';

    protected $fillable = ['nama', 'peran', 'driver', 'url', 'api_key', 'nomor', 'urutan', 'batas_per_menit', 'aktif', 'status_terakhir', 'diperiksa_pada'];

    protected $hidden = ['api_key'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['api_key' => 'encrypted', 'urutan' => 'integer', 'batas_per_menit' => 'integer', 'aktif' => 'boolean', 'diperiksa_pada' => 'datetime'];
    }
}
