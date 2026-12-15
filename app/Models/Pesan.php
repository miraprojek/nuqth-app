<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Satu pesan chat. Pesan bermasalah disembunyikan moderator (tidak dihapus).
 *
 * @property int $id
 * @property int $pesan_thread_id
 * @property int $user_id
 * @property string $isi
 * @property bool $disembunyikan
 * @property int|null $disembunyikan_oleh
 * @property string|null $alasan_sembunyi
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Pesan extends Model
{
    use SoftDeletes;

    protected $table = 'pesan';

    protected $fillable = ['pesan_thread_id', 'user_id', 'isi', 'disembunyikan', 'disembunyikan_oleh', 'alasan_sembunyi'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['disembunyikan' => 'boolean'];
    }

    /** @return BelongsTo<PesanThread, $this> */
    public function thread(): BelongsTo
    {
        return $this->belongsTo(PesanThread::class, 'pesan_thread_id');
    }

    /** @return BelongsTo<User, $this> */
    public function pengirim(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return HasMany<PesanLaporan, $this> */
    public function laporan(): HasMany
    {
        return $this->hasMany(PesanLaporan::class, 'pesan_id');
    }
}
