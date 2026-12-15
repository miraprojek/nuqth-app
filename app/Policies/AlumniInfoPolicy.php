<?php

namespace App\Policies;

/** Akses baca AlumniInfo (Fase 8); penulisan selalu lewat Action. */
final class AlumniInfoPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['alumni.view', 'alumni.kelola']];
    }
}
