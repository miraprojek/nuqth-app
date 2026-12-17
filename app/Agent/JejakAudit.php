<?php

namespace App\Agent;

use Illuminate\Support\Carbon;

/**
 * Salinan baca-saja satu baris audit (Fase 12): dipakai `agent_undo` tanpa menyentuh model AuditLog di luar AuditLogger.
 */
final readonly class JejakAudit
{
    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function __construct(
        public int $id,
        public string $action,
        public ?int $agentTokenId,
        public ?int $subjectId,
        public array $before,
        public array $after,
        public Carbon $createdAt,
    ) {}
}
