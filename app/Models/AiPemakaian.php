<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Satu permintaan ke AiGateway (D-128): penyedia, token, biaya (rupiah bulat) dan status.
 *
 * Status: ok · gagal (semua penyedia gagal) · cadangan_lokal (tanpa LLM) · kuota · batas_laju · nonaktif.
 *
 * @property int $id
 * @property int|null $user_id
 * @property int|null $agent_token_id
 * @property string $fitur
 * @property string|null $penyedia
 * @property string|null $model
 * @property int $token_masuk
 * @property int $token_keluar
 * @property int $biaya
 * @property string $status
 * @property int $durasi_ms
 * @property Carbon $created_at
 */
class AiPemakaian extends Model
{
    public const UPDATED_AT = null;

    /** Status yang dihitung terhadap kuota harian pengguna. */
    public const DIHITUNG = ['ok', 'cadangan_lokal'];

    protected $table = 'ai_pemakaian';

    protected $fillable = ['user_id', 'agent_token_id', 'fitur', 'penyedia', 'model', 'token_masuk', 'token_keluar', 'biaya', 'status', 'durasi_ms', 'created_at'];

    protected function casts(): array
    {
        return ['token_masuk' => 'integer', 'token_keluar' => 'integer', 'biaya' => 'integer', 'durasi_ms' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
