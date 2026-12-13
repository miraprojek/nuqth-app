<?php

namespace App\Models;

use App\Agent\Channel;
use App\Agent\Risk;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Jejak audit yang tidak bisa diubah (SPEC §2 prinsip 2, §14). Ditulis hanya oleh App\Agent\AuditLogger.
 *
 * @property int $id
 * @property int|null $user_id
 * @property Channel $channel
 * @property int|null $agent_token_id
 * @property string $action
 * @property Risk $risk
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property int|null $unit_id
 * @property array<string, mixed>|null $before
 * @property array<string, mixed>|null $after
 * @property array<string, mixed>|null $meta
 * @property string|null $ip
 * @property string|null $user_agent
 * @property Carbon $created_at
 */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'channel',
        'agent_token_id',
        'action',
        'risk',
        'subject_type',
        'subject_id',
        'unit_id',
        'before',
        'after',
        'meta',
        'ip',
        'user_agent',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit log tidak boleh diubah.'));
        static::deleting(fn () => throw new LogicException('Audit log tidak boleh dihapus.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'channel' => Channel::class,
            'risk' => Risk::class,
            'before' => 'array',
            'after' => 'array',
            'meta' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
