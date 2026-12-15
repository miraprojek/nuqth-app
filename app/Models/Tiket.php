<?php

namespace App\Models;

use App\Enums\StatusLayanan;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Tiket Pusat Bantuan; jawaban AI pertama ditandai yakin/tidak yakin (D-099).
 *
 * @property int $id
 * @property string $nomor
 * @property int|null $unit_id
 * @property int $pelapor_id
 * @property string $kategori
 * @property string $judul
 * @property string $isi
 * @property string $prioritas
 * @property StatusLayanan $status
 * @property int|null $ditugaskan_ke
 * @property string|null $ai_jawaban
 * @property bool|null $ai_yakin
 * @property string|null $ai_penyedia
 * @property int|null $kb_artikel_id
 * @property bool|null $ai_membantu
 * @property Carbon|null $selesai_pada
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Tiket extends Model
{
    use HasPembuat, SoftDeletes;

    protected $table = 'tiket';

    protected $fillable = ['nomor', 'unit_id', 'pelapor_id', 'kategori', 'judul', 'isi', 'prioritas', 'status', 'ditugaskan_ke', 'ai_jawaban', 'ai_yakin', 'ai_penyedia', 'kb_artikel_id', 'ai_membantu', 'selesai_pada'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => StatusLayanan::class, 'ai_yakin' => 'boolean', 'ai_membantu' => 'boolean', 'selesai_pada' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function pelapor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pelapor_id');
    }

    /** @return BelongsTo<User, $this> */
    public function petugas(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ditugaskan_ke');
    }

    /** @return HasMany<TiketBalasan, $this> */
    public function balasan(): HasMany
    {
        return $this->hasMany(TiketBalasan::class, 'tiket_id');
    }

    /** @return BelongsTo<KbArtikel, $this> */
    public function artikel(): BelongsTo
    {
        return $this->belongsTo(KbArtikel::class, 'kb_artikel_id');
    }
}
