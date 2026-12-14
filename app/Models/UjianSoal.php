<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Butir soal dalam ujian beserta bobotnya.
 *
 * @property int $id
 * @property int $ujian_id
 * @property int $soal_id
 * @property int $urutan
 * @property int $bobot
 * @property-read Soal $soal
 */
class UjianSoal extends Model
{
    protected $table = 'ujian_soal';

    protected $fillable = ['ujian_id', 'soal_id', 'urutan', 'bobot'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['urutan' => 'integer', 'bobot' => 'integer'];
    }

    /** @return BelongsTo<Soal, $this> */
    public function soal(): BelongsTo
    {
        return $this->belongsTo(Soal::class)->withoutGlobalScopes()->withTrashed();
    }
}
