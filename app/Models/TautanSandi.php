<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Tautan atur-sandi sekali pakai (hanya hash token yang disimpan; token asli hanya dikirim lewat WA/email).
 *
 * @property int $id
 * @property int $user_id
 * @property string $token_hash
 * @property string $tujuan
 * @property Carbon $kedaluwarsa_pada
 * @property Carbon|null $dipakai_pada
 * @property-read User $user
 */
class TautanSandi extends Model
{
    protected $table = 'tautan_sandi';

    protected $fillable = ['user_id', 'token_hash', 'tujuan', 'kedaluwarsa_pada', 'dipakai_pada'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['kedaluwarsa_pada' => 'datetime', 'dipakai_pada' => 'datetime'];
    }

    public static function hash(string $token): string
    {
        return hash_hmac('sha256', $token, (string) config('app.key'));
    }

    public static function cari(string $token): ?self
    {
        return self::query()->where('token_hash', self::hash($token))->whereNull('dipakai_pada')->where('kedaluwarsa_pada', '>', now())->first();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
