<?php

namespace App\Agent;

use App\Actions\Action;

/**
 * Antrean persetujuan manusia untuk Action yang tidak boleh langsung dijalankan agent (SPEC §13.5 R2).
 *
 * Implementasi: `AntreanAgent` (tabel `agent_aksi`, halaman Antrean Persetujuan Agent, D-127).
 */
interface ApprovalQueue
{
    /**
     * @param  array<string, mixed>  $input  input yang sudah tervalidasi
     * @param  Risk|null  $risiko  risiko efektif (bisa lebih tinggi dari risiko Action)
     */
    public function submit(Action $action, Actor $actor, array $input, ?Risk $risiko = null): ActionResult;
}
