<?php

namespace App\Policies;

/** Akses baca Alumni (Fase 8); penulisan selalu lewat Action. */
final class AlumniPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['alumni.view', 'alumni.kelola', 'alumni.tracer']];
    }
}
