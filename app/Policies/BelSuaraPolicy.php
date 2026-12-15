<?php

namespace App\Policies;

/** Akses baca BelSuara (Fase 8); penulisan selalu lewat Action. */
final class BelSuaraPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['bel.kelola']];
    }
}
