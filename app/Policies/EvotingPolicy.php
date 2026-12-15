<?php

namespace App\Policies;

/** Akses baca Evoting (Fase 8); penulisan selalu lewat Action. */
final class EvotingPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['evoting.view', 'evoting.kelola', 'evoting.pilih']];
    }
}
