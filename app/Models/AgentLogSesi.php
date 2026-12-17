<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Jejak satu panggilan tool MCP (D-126). Input disimpan sudah dimasking.
 *
 * @property int $id
 * @property int $agent_token_id
 * @property string $tool
 * @property string $risiko
 * @property bool $menulis
 * @property string $status
 * @property array<string, mixed>|null $input
 * @property int $durasi_ms
 * @property string|null $kode_galat
 * @property int|null $agent_aksi_id
 * @property int|null $audit_log_id
 * @property Carbon $created_at
 * @property-read AgentToken $token
 */
class AgentLogSesi extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'agent_log_sesi';

    protected $fillable = ['agent_token_id', 'tool', 'risiko', 'menulis', 'status', 'input', 'durasi_ms', 'kode_galat', 'agent_aksi_id', 'audit_log_id', 'created_at'];

    protected function casts(): array
    {
        return ['input' => 'array', 'menulis' => 'boolean', 'durasi_ms' => 'integer'];
    }

    /** @return BelongsTo<AgentToken, $this> */
    public function token(): BelongsTo
    {
        return $this->belongsTo(AgentToken::class, 'agent_token_id');
    }
}
