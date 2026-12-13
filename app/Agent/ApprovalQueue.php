<?php

namespace App\Agent;

use App\Actions\Action;

/**
 * Antrean persetujuan manusia untuk Action yang tidak boleh langsung dijalankan agent (SPEC §13.5 R2).
 *
 * Implementasi nyata (tabel `agent_actions`, halaman Antrean Persetujuan Agent) dibuat di Fase 12.
 */
interface ApprovalQueue
{
    /**
     * @param  array<string, mixed>  $input  input yang sudah tervalidasi
     */
    public function submit(Action $action, Actor $actor, array $input): ActionResult;
}
