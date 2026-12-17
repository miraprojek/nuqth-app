<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Sesi belajar AI Tutor milik satu santri (D-131). Riwayat dapat dibaca wali kelas/musyrif binaan (diaudit).
 *
 * @property int $id
 * @property int $santri_id
 * @property int $user_id
 * @property int|null $mapel_id
 * @property string $mode
 * @property string $judul
 * @property bool $ditandai
 * @property string|null $alasan_ditandai
 * @property Carbon|null $terakhir_aktif_pada
 * @property Carbon $created_at
 * @property-read Santri $santri
 * @property-read Mapel|null $mapel
 */
class AiTutorSesi extends Model
{
    use SoftDeletes;

    public const MODE = ['tanya' => 'Tanya materi', 'latihan' => 'Latihan kilat', 'hafalan' => 'Uji hafalan'];

    protected $table = 'ai_tutor_sesi';

    protected $fillable = ['santri_id', 'user_id', 'mapel_id', 'mode', 'judul', 'ditandai', 'alasan_ditandai', 'terakhir_aktif_pada'];

    protected function casts(): array
    {
        return ['ditandai' => 'boolean', 'terakhir_aktif_pada' => 'datetime'];
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class);
    }

    /** @return BelongsTo<Mapel, $this> */
    public function mapel(): BelongsTo
    {
        return $this->belongsTo(Mapel::class);
    }

    /** @return HasMany<AiTutorPesan, $this> */
    public function pesan(): HasMany
    {
        return $this->hasMany(AiTutorPesan::class, 'ai_tutor_sesi_id')->orderBy('id');
    }
}
