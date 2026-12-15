<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Jawaban anonim survei rasa aman. Sengaja tanpa santri_id, user, IP, maupun updated_at.
 *
 * @property int $id
 * @property int $survei_aman_id
 * @property int|null $kelas_id
 * @property string|null $jk
 * @property array<string, int> $jawaban
 * @property int $skor
 * @property bool $merasa_tidak_aman
 * @property Carbon|null $created_at
 */
class SurveiAmanJawaban extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'survei_aman_jawaban';

    protected $fillable = ['survei_aman_id', 'kelas_id', 'jk', 'jawaban', 'skor', 'merasa_tidak_aman'];

    protected function casts(): array
    {
        return ['jawaban' => 'array', 'skor' => 'integer', 'merasa_tidak_aman' => 'boolean'];
    }
}
