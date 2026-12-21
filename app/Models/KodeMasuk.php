<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Kode masuk lewat email (Tahap 12A, D-133): hanya hash yang disimpan, 10 menit, sekali pakai, maks 5 percobaan.
 *
 * @property int $id
 * @property int $user_id
 * @property string $kode_hash
 * @property Carbon $kedaluwarsa_pada
 * @property Carbon|null $dipakai_pada
 * @property int $percobaan
 * @property string|null $ip
 * @property-read User $user
 */
class KodeMasuk extends Model
{
    public const MAKS_PERCOBAAN = 5;

    public const MENIT_BERLAKU = 10;

    protected $table = 'kode_masuk';

    protected $fillable = ['user_id', 'kode_hash', 'kedaluwarsa_pada', 'dipakai_pada', 'percobaan', 'ip'];

    protected $hidden = ['kode_hash'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['kedaluwarsa_pada' => 'datetime', 'dipakai_pada' => 'datetime', 'percobaan' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
