<?php

namespace App\Policies;

/** Akses baca RktProgram (Fase 9); penulisan selalu lewat Action. */
final class RktProgramPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['mutu.view', 'mutu.kelola']];
    }
}
