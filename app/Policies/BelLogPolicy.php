<?php

namespace App\Policies;

/** Akses baca BelLog (Fase 8); penulisan selalu lewat Action. */
final class BelLogPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['bel.view', 'bel.kelola', 'bel.bunyikan']];
    }
}
