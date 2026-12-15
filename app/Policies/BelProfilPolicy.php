<?php

namespace App\Policies;

/** Akses baca BelProfil (Fase 8); penulisan selalu lewat Action. */
final class BelProfilPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['bel.view', 'bel.kelola', 'bel.bunyikan']];
    }
}
