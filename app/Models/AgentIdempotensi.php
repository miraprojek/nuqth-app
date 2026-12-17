<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Hasil panggilan tool tulis ber-`idempotency_key` per token agent (24 jam, D-126).
 *
 * @property int $id
 * @property int $agent_token_id
 * @property string $tool
 * @property string $kunci
 * @property string $hash_input
 * @property string $hasil
 * @property Carbon $kedaluwarsa_pada
 */
class AgentIdempotensi extends Model
{
    protected $table = 'agent_idempotensi';

    protected $fillable = ['agent_token_id', 'tool', 'kunci', 'hash_input', 'hasil', 'kedaluwarsa_pada'];

    protected function casts(): array
    {
        return ['kedaluwarsa_pada' => 'datetime'];
    }
}
