<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Pertanyaan survei: pilihan|ganda|skala|teks.
 *
 * @property int $id
 * @property int $survei_id
 * @property int $urutan
 * @property string $teks
 * @property string $jenis
 * @property list<string>|null $opsi
 * @property bool $wajib
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class SurveiPertanyaan extends Model
{
    protected $table = 'survei_pertanyaan';

    protected $fillable = ['survei_id', 'urutan', 'teks', 'jenis', 'opsi', 'wajib'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['urutan' => 'integer', 'opsi' => 'array', 'wajib' => 'boolean'];
    }

    /** @return BelongsTo<Survei, $this> */
    public function survei(): BelongsTo
    {
        return $this->belongsTo(Survei::class, 'survei_id');
    }
}
