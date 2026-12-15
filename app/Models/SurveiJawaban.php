<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Jawaban per pertanyaan.
 *
 * @property int $id
 * @property int $survei_respon_id
 * @property int $survei_pertanyaan_id
 * @property string $nilai
 */
class SurveiJawaban extends Model
{
    protected $table = 'survei_jawaban';

    protected $fillable = ['survei_respon_id', 'survei_pertanyaan_id', 'nilai'];

    public $timestamps = false;

    /** @return BelongsTo<SurveiPertanyaan, $this> */
    public function pertanyaan(): BelongsTo
    {
        return $this->belongsTo(SurveiPertanyaan::class, 'survei_pertanyaan_id');
    }
}
