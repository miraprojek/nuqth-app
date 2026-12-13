<?php

namespace App\Agent;

use Illuminate\Database\Eloquent\Model;

/**
 * Hasil terstruktur sebuah Action (SPEC §4.1, §13.8).
 *
 * `subject`, `before`, dan `after` dipakai ActionRunner untuk menulis audit log.
 */
final readonly class ActionResult
{
    /**
     * @param  list<string>  $warnings
     * @param  list<string>  $nextSteps
     * @param  array<string, mixed>|null  $approval
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function __construct(
        public ResultStatus $status,
        public mixed $data = null,
        public ?string $message = null,
        public array $warnings = [],
        public array $nextSteps = [],
        public ?array $approval = null,
        public ?Model $subject = null,
        public ?array $before = null,
        public ?array $after = null,
        public bool $dryRun = false,
    ) {}

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     * @param  list<string>  $warnings
     */
    public static function ok(
        mixed $data = null,
        ?Model $subject = null,
        ?array $before = null,
        ?array $after = null,
        array $warnings = [],
        ?string $message = null,
    ): self {
        return new self(
            status: ResultStatus::Ok,
            data: $data,
            message: $message,
            warnings: $warnings,
            subject: $subject,
            before: $before,
            after: $after,
        );
    }

    public static function rejected(string $message): self
    {
        return new self(status: ResultStatus::Rejected, message: $message);
    }

    /**
     * @param  array<string, mixed>  $approval
     */
    public static function pendingApproval(array $approval, string $message): self
    {
        return new self(
            status: ResultStatus::PendingApproval,
            message: $message,
            nextSteps: ['Panggil agent_aksi_status setelah disetujui'],
            approval: $approval,
        );
    }

    public function asDryRun(): self
    {
        return new self(
            status: $this->status,
            data: $this->data,
            message: $this->message,
            warnings: $this->warnings,
            nextSteps: $this->nextSteps,
            approval: $this->approval,
            subject: null,
            before: $this->before,
            after: $this->after,
            dryRun: true,
        );
    }

    public function isOk(): bool
    {
        return $this->status === ResultStatus::Ok;
    }

    /** Action berhasil tetapi tidak ada yang berubah (tidak perlu baris audit). */
    public function changedNothing(): bool
    {
        return $this->subject === null && $this->before === [] && $this->after === [];
    }

    /**
     * Format hasil untuk API/MCP (SPEC §13.8).
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'status' => $this->status->value,
            'message' => $this->message,
            'data' => $this->data,
            'warnings' => $this->warnings,
            'approval' => $this->approval,
            'next_steps' => $this->nextSteps,
            'dry_run' => $this->dryRun ?: null,
            'preview' => $this->dryRun ? ['before' => $this->before, 'after' => $this->after] : null,
        ], fn (mixed $value): bool => $value !== null);
    }
}
