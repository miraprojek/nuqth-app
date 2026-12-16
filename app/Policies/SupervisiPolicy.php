<?php

namespace App\Policies;

/** Akses baca Supervisi (Fase 9); penulisan selalu lewat Action. */
final class SupervisiPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['kinerja.supervisi', 'kinerja.view', 'kinerja.mandiri']];
    }
}
