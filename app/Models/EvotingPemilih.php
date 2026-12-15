<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Daftar pemilih: hanya penanda sudah memilih, tanpa pilihan & tanpa waktu.
 *
 * @property int $id
 * @property int $evoting_id
 * @property int|null $santri_id
 * @property int|null $user_id
 * @property string|null $kode
 * @property string|null $kode_hash
 * @property bool $sudah_memilih
 */
class EvotingPemilih extends Model
{
    protected $table = 'evoting_pemilih';

    protected $fillable = ['evoting_id', 'santri_id', 'user_id', 'kode', 'kode_hash', 'sudah_memilih'];

    public $timestamps = false;

    protected $hidden = ['kode', 'kode_hash'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['kode' => 'encrypted', 'sudah_memilih' => 'boolean'];
    }

    /** @return BelongsTo<Evoting, $this> */
    public function evoting(): BelongsTo
    {
        return $this->belongsTo(Evoting::class, 'evoting_id');
    }

    /** @return BelongsTo<Santri, $this> */
    public function santri(): BelongsTo
    {
        return $this->belongsTo(Santri::class, 'santri_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
