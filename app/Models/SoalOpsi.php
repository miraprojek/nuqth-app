<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Opsi jawaban PG/PG kompleks, atau pasangan kiri–kanan soal menjodohkan.
 *
 * @property int $id
 * @property int $soal_id
 * @property int $urutan
 * @property string $teks
 * @property string|null $pasangan
 * @property bool $is_benar
 * @property-read Soal $soal
 */
class SoalOpsi extends Model
{
    protected $table = 'soal_opsi';

    protected $fillable = ['soal_id', 'urutan', 'teks', 'pasangan', 'is_benar'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['urutan' => 'integer', 'is_benar' => 'boolean'];
    }

    /** @return BelongsTo<Soal, $this> */
    public function soal(): BelongsTo
    {
        return $this->belongsTo(Soal::class)->withoutGlobalScopes();
    }

    /** Huruf opsi A, B, C… berdasar urutan asli. */
    public function huruf(): string
    {
        return chr(64 + $this->urutan);
    }
}
