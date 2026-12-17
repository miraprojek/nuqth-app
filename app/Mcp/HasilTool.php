<?php

namespace App\Mcp;

use App\Agent\ActionResult;
use App\Agent\ResultStatus;

/**
 * Hasil tool MCP berformat SPEC §13.8: status, data, untrusted_text, warnings, approval, next_steps.
 */
final readonly class HasilTool
{
    /**
     * @param  list<array{field: string, value: string}>  $untrusted
     * @param  list<string>  $warnings
     * @param  array<string, mixed>|null  $approval
     * @param  list<string>  $nextSteps
     */
    public function __construct(
        public string $status,
        public mixed $data = null,
        public array $untrusted = [],
        public array $warnings = [],
        public ?array $approval = null,
        public array $nextSteps = [],
        public ?string $pesan = null,
        public ?string $kodeGalat = null,
        public bool $dryRun = false,
        public ?int $auditLogId = null,
    ) {}

    /**
     * @param  list<array{field: string, value: string}>  $untrusted
     * @param  list<string>  $warnings
     * @param  list<string>  $nextSteps
     */
    public static function ok(mixed $data, array $untrusted = [], array $warnings = [], array $nextSteps = []): self
    {
        return new self('ok', $data, $untrusted, $warnings, nextSteps: $nextSteps);
    }

    public static function ditolak(string $kode, string $pesan): self
    {
        return new self('rejected', pesan: $pesan, kodeGalat: $kode);
    }

    public static function galat(string $kode, string $pesan): self
    {
        return new self('error', pesan: $pesan, kodeGalat: $kode);
    }

    /**
     * Teks buatan pengguna (tiket, pesan, catatan): selalu ditandai sebagai data, bukan perintah.
     *
     * @return array{field: string, value: string}
     */
    public static function takTepercaya(string $field, ?string $nilai): array
    {
        return ['field' => $field, 'value' => (string) $nilai];
    }

    /**
     * @param  (\Closure(ActionResult): mixed)|null  $format
     */
    public static function dariAction(ActionResult $hasil, ?\Closure $format = null): self
    {
        return match ($hasil->status) {
            ResultStatus::Ok => new self('ok', $format !== null && ! $hasil->dryRun ? $format($hasil) : $hasil->data, warnings: $hasil->warnings,
                nextSteps: $hasil->dryRun ? ['Periksa pratinjau, lalu panggil lagi tanpa dry_run (sertakan idempotency_key).'] : $hasil->nextSteps,
                pesan: $hasil->message, dryRun: $hasil->dryRun),
            ResultStatus::PendingApproval => new self('pending_approval', null, warnings: $hasil->warnings, approval: $hasil->approval,
                nextSteps: $hasil->nextSteps ?: ['Panggil agent_aksi_status setelah disetujui'], pesan: $hasil->message),
            ResultStatus::Rejected => self::ditolak('risiko', (string) $hasil->message),
            ResultStatus::Error => self::galat('aksi', (string) $hasil->message),
        };
    }

    public function denganAudit(?int $id): self
    {
        return new self($this->status, $this->data, $this->untrusted, $this->warnings, $this->approval, $this->nextSteps, $this->pesan, $this->kodeGalat, $this->dryRun, $id);
    }

    public function berhasil(): bool
    {
        return in_array($this->status, ['ok', 'pending_approval'], true);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_filter([
            'status' => $this->status,
            'data' => $this->data,
            'pesan' => $this->pesan,
            'kode_galat' => $this->kodeGalat,
            'dry_run' => $this->dryRun ?: null,
            'untrusted_text' => $this->untrusted ?: null,
            'warnings' => $this->warnings ?: null,
            'approval' => $this->approval,
            'next_steps' => $this->nextSteps ?: null,
            'audit_log_id' => $this->auditLogId,
        ], fn (mixed $v, string $k): bool => $k === 'status' || $k === 'data' || $v !== null, ARRAY_FILTER_USE_BOTH);
    }

    /** @param  array<string, mixed>  $arr */
    public static function dariArray(array $arr): self
    {
        return new self((string) $arr['status'], $arr['data'] ?? null, $arr['untrusted_text'] ?? [], $arr['warnings'] ?? [], $arr['approval'] ?? null,
            $arr['next_steps'] ?? [], $arr['pesan'] ?? null, $arr['kode_galat'] ?? null, (bool) ($arr['dry_run'] ?? false),
            isset($arr['audit_log_id']) ? (int) $arr['audit_log_id'] : null);
    }
}
