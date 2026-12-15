<?php

namespace App\Policies;

/** Akses baca TracerRespon (Fase 8); penulisan selalu lewat Action. */
final class TracerResponPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['alumni.view', 'alumni.tracer']];
    }
}
