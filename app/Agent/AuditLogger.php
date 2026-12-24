<?php

namespace App\Agent;

use App\Actions\Action;
use App\Models\AuditLog;
use App\Support\Masker;
use Illuminate\Database\Eloquent\Model;

/**
 * Menulis satu baris audit_logs untuk setiap Action yang mengubah data (SPEC §2 prinsip 2).
 */
final class AuditLogger
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function record(Action $action, Actor $actor, ActionResult $result, array $input): AuditLog
    {
        return AuditLog::create([
            'user_id' => $actor->userId,
            'channel' => $actor->channel,
            'agent_token_id' => $actor->agentTokenId,
            'action' => $action->key(),
            'risk' => $action->risk(),
            'subject_type' => $result->subject?->getMorphClass(),
            'subject_id' => $result->subject?->getKey(),
            'before' => $result->before === null ? null : Masker::payload($result->before),
            'after' => $result->after === null ? null : Masker::payload($result->after),
            'meta' => array_filter([
                'title' => $action->title(),
                'perangkat_id' => $actor->perangkatId,
                'peserta_ujian_id' => $actor->pesertaUjianId,
                'api_token_id' => $actor->apiTokenId,
                'agent_aksi_id' => $actor->agentAksiId,
                'disetujui_oleh' => $actor->disetujuiOleh,
                'input' => Masker::payload($action->auditInput($input)),
                'warnings' => $result->warnings ?: null,
            ]),
            'ip' => $actor->ip,
            'user_agent' => $actor->userAgent === null ? null : mb_substr($actor->userAgent, 0, 255),
        ]);
    }

    /**
     * Catat akses baca yang wajib diaudit tetapi tidak lewat Action (mis. `api.akses_sensitif`, D-120).
     * Tidak menyimpan isi data, hanya metadata.
     *
     * @param  array<string, mixed>  $meta
     */
    public function catatAkses(string $aksi, string $judul, Actor $actor, array $meta = [], Risk $risk = Risk::R0): AuditLog
    {
        return AuditLog::create([
            'user_id' => $actor->userId,
            'channel' => $actor->channel,
            'agent_token_id' => $actor->agentTokenId,
            'action' => $aksi,
            'risk' => $risk,
            'meta' => array_filter(['title' => $judul, 'api_token_id' => $actor->apiTokenId, ...$meta], fn (mixed $v): bool => $v !== null),
            'ip' => $actor->ip,
            'user_agent' => $actor->userAgent === null ? null : mb_substr($actor->userAgent, 0, 255),
        ]);
    }

    /** Baca satu baris audit sebagai salinan baca-saja (agent_undo). */
    public function jejak(?int $id): ?JejakAudit
    {
        $a = $id === null ? null : AuditLog::query()->find($id);

        return $a === null ? null : new JejakAudit(
            id: $a->id,
            action: (string) $a->action,
            agentTokenId: $a->agent_token_id === null ? null : (int) $a->agent_token_id,
            subjectId: $a->subject_id === null ? null : (int) $a->subject_id,
            before: (array) ($a->before ?? []),
            after: (array) ($a->after ?? []),
            createdAt: $a->created_at,
        );
    }

    /** Sudahkah baris audit ini diurungkan oleh aksi `$aksiUrung`? */
    public function sudahDiurungkan(string $aksiUrung, int $auditId): bool
    {
        return AuditLog::query()->where('action', $aksiUrung)->where('meta->input->audit_log_id', $auditId)->exists();
    }

    /** Pernahkah aksi `$aksi` tercatat untuk subjek ini (mis. kartu ujian sudah dicetak)? */
    public function pernahUntuk(string $aksi, Model $subjek): bool
    {
        return AuditLog::query()->where('action', $aksi)->where('subject_type', $subjek->getMorphClass())->where('subject_id', $subjek->getKey())->exists();
    }

    /** ID baris audit terakhir milik token agent untuk aksi tertentu (dikembalikan tool MCP sebagai audit_log_id). */
    public function terakhirOlehToken(?int $tokenId, string $aksi): ?int
    {
        if ($tokenId === null) {
            return null;
        }
        $id = AuditLog::query()->where('agent_token_id', $tokenId)->where('action', $aksi)->max('id');

        return is_numeric($id) ? (int) $id : null;
    }
}
