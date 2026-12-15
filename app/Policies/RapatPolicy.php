<?php

namespace App\Policies;

/** Akses baca Rapat (Fase 8); penulisan selalu lewat Action. */
final class RapatPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['rapat.view', 'rapat.kelola']];
    }
}
