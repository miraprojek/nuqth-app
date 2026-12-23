<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $reward_pegawai_id
 * @property int $pegawai_id
 * @property int $jumlah
 * @property-read Pegawai $pegawai
 */
class RewardPegawaiItem extends Model
{
    public $timestamps = false;

    protected $table = 'reward_pegawai_item';

    protected $fillable = ['pegawai_id', 'jumlah'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['jumlah' => 'integer'];
    }

    /** @return BelongsTo<Pegawai, $this> */
    public function pegawai(): BelongsTo
    {
        return $this->belongsTo(Pegawai::class)->withoutGlobalScopes();
    }
}
