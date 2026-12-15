<?php

namespace App\Models;

use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Suara bel: berkas audio atau teks TTS.
 *
 * @property int $id
 * @property string $nama
 * @property string $jenis
 * @property string|null $berkas
 * @property string|null $teks_tts
 * @property int|null $durasi_detik
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class BelSuara extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'bel_suara';

    protected $fillable = ['nama', 'jenis', 'berkas', 'teks_tts', 'durasi_detik'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['durasi_detik' => 'integer'];
    }
}
