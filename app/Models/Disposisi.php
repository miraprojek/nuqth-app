<?php

namespace App\Models;

use App\Enums\StatusLayanan;
use App\Models\Concerns\HasPembuat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Disposisi pimpinan atas surat masuk.
 *
 * @property int $id
 * @property int $surat_masuk_id
 * @property int $dari_user_id
 * @property int $kepada_user_id
 * @property string $instruksi
 * @property Carbon|null $batas_waktu
 * @property StatusLayanan $status
 * @property string|null $catatan_tindak
 * @property Carbon|null $selesai_pada
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Disposisi extends Model
{
    use HasPembuat;

    protected $table = 'disposisi';

    protected $fillable = ['surat_masuk_id', 'dari_user_id', 'kepada_user_id', 'instruksi', 'batas_waktu', 'status', 'catatan_tindak', 'selesai_pada'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['batas_waktu' => 'date', 'status' => StatusLayanan::class, 'selesai_pada' => 'datetime'];
    }

    /** @return BelongsTo<SuratMasuk, $this> */
    public function surat(): BelongsTo
    {
        return $this->belongsTo(SuratMasuk::class, 'surat_masuk_id');
    }

    /** @return BelongsTo<User, $this> */
    public function dari(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dari_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function kepada(): BelongsTo
    {
        return $this->belongsTo(User::class, 'kepada_user_id');
    }
}
