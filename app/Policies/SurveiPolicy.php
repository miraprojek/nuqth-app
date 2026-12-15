<?php

namespace App\Policies;

/** Akses baca Survei (Fase 8); penulisan selalu lewat Action. */
final class SurveiPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['survei.view', 'survei.kelola', 'survei.isi']];
    }
}
