<?php

namespace App\Policies;

/** Akses baca Sop (Fase 9); penulisan selalu lewat Action. */
final class SopPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['mutu.view', 'mutu.kelola']];
    }
}
