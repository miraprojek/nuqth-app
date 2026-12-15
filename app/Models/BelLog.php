<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Riwayat bel berbunyi (jadwal/manual); diputar Layar Bel.
 *
 * @property int $id
 * @property int|null $unit_id
 * @property int|null $bel_jadwal_id
 * @property Carbon $tanggal
 * @property Carbon $dibunyikan_pada
 * @property string $label
 * @property string $jenis
 * @property string|null $audio_url
 * @property string|null $teks_tts
 * @property int|null $user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class BelLog extends Model
{
    protected $table = 'bel_log';

    protected $fillable = ['unit_id', 'bel_jadwal_id', 'tanggal', 'dibunyikan_pada', 'label', 'jenis', 'audio_url', 'teks_tts', 'user_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['tanggal' => 'date', 'dibunyikan_pada' => 'datetime'];
    }
}
