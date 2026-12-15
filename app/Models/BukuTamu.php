<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use App\Models\Concerns\TerikatUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Buku tamu (petugas atau tablet kiosk).
 *
 * @property int $id
 * @property int|null $unit_id
 * @property string $nama
 * @property string|null $instansi
 * @property string|null $phone
 * @property string $keperluan
 * @property string|null $bertemu
 * @property int $jumlah_orang
 * @property Carbon $masuk_pada
 * @property Carbon|null $keluar_pada
 * @property string $sumber
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class BukuTamu extends Model
{
    use HasPembuat, SoftDeletes, TerikatUnit;

    protected $table = 'buku_tamu';

    protected $fillable = ['unit_id', 'nama', 'instansi', 'phone', 'keperluan', 'bertemu', 'jumlah_orang', 'masuk_pada', 'keluar_pada', 'sumber'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['jumlah_orang' => 'integer', 'masuk_pada' => 'datetime', 'keluar_pada' => 'datetime'];
    }

    public static function termasukSemuaUnit(): bool
    {
        return true;
    }
}
