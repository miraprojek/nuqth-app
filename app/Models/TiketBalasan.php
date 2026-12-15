<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Balasan tiket (petugas, pelapor, atau AI).
 *
 * @property int $id
 * @property int $tiket_id
 * @property int|null $user_id
 * @property bool $dari_ai
 * @property bool $internal
 * @property string $isi
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class TiketBalasan extends Model
{
    protected $table = 'tiket_balasan';

    protected $fillable = ['tiket_id', 'user_id', 'dari_ai', 'internal', 'isi'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['dari_ai' => 'boolean', 'internal' => 'boolean'];
    }

    /** @return BelongsTo<Tiket, $this> */
    public function tiket(): BelongsTo
    {
        return $this->belongsTo(Tiket::class, 'tiket_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
