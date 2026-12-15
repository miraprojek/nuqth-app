<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Satu respon per responden (hash), tanpa identitas bila survei anonim.
 *
 * @property int $id
 * @property int $survei_id
 * @property string $responden_hash
 * @property int|null $user_id
 * @property Carbon $tanggal
 */
class SurveiRespon extends Model
{
    protected $table = 'survei_respon';

    protected $fillable = ['survei_id', 'responden_hash', 'user_id', 'tanggal'];

    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['tanggal' => 'date'];
    }

    /** @return BelongsTo<Survei, $this> */
    public function survei(): BelongsTo
    {
        return $this->belongsTo(Survei::class, 'survei_id');
    }

    /** @return HasMany<SurveiJawaban, $this> */
    public function jawaban(): HasMany
    {
        return $this->hasMany(SurveiJawaban::class, 'survei_respon_id');
    }
}
