<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Token REST API v1 (D-120): Sanctum personal access token + daftar IP, catatan, pembuat.
 * Nilai token hanya ditampilkan sekali saat dibuat; yang disimpan hash SHA-256.
 *
 * @property int $id
 * @property string $tokenable_type
 * @property int $tokenable_id
 * @property string $name
 * @property list<string>|null $abilities
 * @property list<string>|null $ip_diizinkan
 * @property string|null $catatan
 * @property int|null $created_by
 * @property Carbon|null $last_used_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class TokenApi extends PersonalAccessToken
{
    protected $table = 'personal_access_tokens';

    protected $fillable = ['name', 'token', 'abilities', 'expires_at', 'ip_diizinkan', 'catatan', 'created_by'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['abilities' => 'json', 'last_used_at' => 'datetime', 'expires_at' => 'datetime', 'ip_diizinkan' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function pemilik(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tokenable_id');
    }

    /** @return BelongsTo<User, $this> */
    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function kedaluwarsa(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /** @return list<string> */
    public function skop(): array
    {
        return $this->abilities ?? [];
    }
}
