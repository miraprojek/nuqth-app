<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Status tur panduan interaktif per pengguna & skenario (D-129): `selesai` atau `dilewati`.
 *
 * @property int $id
 * @property int $user_id
 * @property string $skenario
 * @property int $versi
 * @property string $status
 * @property int $langkah_terakhir
 * @property Carbon $updated_at
 */
class TurProgres extends Model
{
    protected $table = 'tur_progres';

    protected $fillable = ['user_id', 'skenario', 'versi', 'status', 'langkah_terakhir'];

    protected function casts(): array
    {
        return ['versi' => 'integer', 'langkah_terakhir' => 'integer'];
    }
}
