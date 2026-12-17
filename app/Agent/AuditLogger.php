<?php

namespace App\Agent;

use App\Actions\Action;
use App\Models\AuditLog;
use App\Support\Masker;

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
                'input' => Masker::payload($input),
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
}
