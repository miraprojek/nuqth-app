<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $ai_tutor_sesi_id
 * @property string $peran santri|tutor
 * @property string $isi
 * @property bool $di_luar_koridor
 * @property string|null $penyedia
 * @property Carbon $created_at
 * @property-read AiTutorSesi $sesi
 */
class AiTutorPesan extends Model
{
    use SoftDeletes;

    protected $table = 'ai_tutor_pesan';

    protected $fillable = ['ai_tutor_sesi_id', 'peran', 'isi', 'di_luar_koridor', 'penyedia'];

    protected function casts(): array
    {
        return ['di_luar_koridor' => 'boolean'];
    }

    /** @return BelongsTo<AiTutorSesi, $this> */
    public function sesi(): BelongsTo
    {
        return $this->belongsTo(AiTutorSesi::class, 'ai_tutor_sesi_id');
    }
}
