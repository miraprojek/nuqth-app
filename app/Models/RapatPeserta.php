<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Peserta rapat.
 *
 * @property int $id
 * @property int $rapat_id
 * @property int $user_id
 * @property bool|null $hadir
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class RapatPeserta extends Model
{
    protected $table = 'rapat_peserta';

    protected $fillable = ['rapat_id', 'user_id', 'hadir'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['hadir' => 'boolean'];
    }

    /** @return BelongsTo<Rapat, $this> */
    public function rapat(): BelongsTo
    {
        return $this->belongsTo(Rapat::class, 'rapat_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
