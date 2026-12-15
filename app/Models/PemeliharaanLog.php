<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Riwayat pelaksanaan pemeliharaan.
 *
 * @property int $id
 * @property int $pemeliharaan_jadwal_id
 * @property Carbon $tanggal
 * @property string $hasil
 * @property int|null $biaya
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PemeliharaanLog extends Model
{
    use HasPembuat;

    protected $table = 'pemeliharaan_log';

    protected $fillable = ['pemeliharaan_jadwal_id', 'tanggal', 'hasil', 'biaya'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['tanggal' => 'date', 'biaya' => 'integer'];
    }
}
