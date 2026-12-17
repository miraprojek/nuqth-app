<?php

namespace App\Agent;

/**
 * Memutuskan apakah sebuah Action boleh langsung jalan (SPEC §13.5).
 *
 * - Manusia & sistem: selalu Execute (izin dicek oleh Action::authorize).
 * - Agent: R0 jalan; R1 jalan bila token mengizinkan R1, selain itu perlu persetujuan;
 *   R2 selalu perlu persetujuan manusia; R3 selalu ditolak.
 * - Agent yang membawa `agentAksiId` (aksi R2 yang sudah disetujui manusia, D-127): jalan, kecuali R3.
 */
final class RiskPolicy
{
    public function decide(Risk $risk, Actor $actor): Decision
    {
        if (! $actor->isAgent()) {
            return Decision::Execute;
        }

        if ($actor->agentAksiId !== null && $risk !== Risk::R3) {
            return Decision::Execute;
        }

        return match ($risk) {
            Risk::R0 => Decision::Execute,
            Risk::R1 => Risk::R1->isAtMost($actor->maxDirectRisk) ? Decision::Execute : Decision::RequireApproval,
            Risk::R2 => Decision::RequireApproval,
            Risk::R3 => Decision::Reject,
        };
    }
}
