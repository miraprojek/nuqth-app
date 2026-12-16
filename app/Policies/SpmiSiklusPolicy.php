<?php

namespace App\Policies;

/** Akses baca SpmiSiklus (Fase 9); penulisan selalu lewat Action. */
final class SpmiSiklusPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['mutu.view', 'mutu.kelola']];
    }
}
