<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Keanggotaan percakapan.
 *
 * @property int $id
 * @property int $pesan_thread_id
 * @property int $user_id
 * @property string $peran
 * @property Carbon|null $terakhir_dibaca
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class PesanAnggota extends Model
{
    protected $table = 'pesan_anggota';

    protected $fillable = ['pesan_thread_id', 'user_id', 'peran', 'terakhir_dibaca'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['terakhir_dibaca' => 'datetime'];
    }

    /** @return BelongsTo<PesanThread, $this> */
    public function thread(): BelongsTo
    {
        return $this->belongsTo(PesanThread::class, 'pesan_thread_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
