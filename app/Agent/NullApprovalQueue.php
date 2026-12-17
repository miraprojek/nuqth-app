<?php

namespace App\Agent;

use App\Actions\Action;

/**
 * Implementasi sementara (Fase 0–11): belum ada antrean, jadi pengajuan ditolak dengan aman.
 */
final class NullApprovalQueue implements ApprovalQueue
{
    public function submit(Action $action, Actor $actor, array $input, ?Risk $risiko = null): ActionResult
    {
        return ActionResult::rejected(
            'Tindakan ini memerlukan persetujuan manusia, tetapi antrean persetujuan agent belum tersedia (Fase 12).',
        );
    }
}
