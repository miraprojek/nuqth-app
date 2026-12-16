<?php

namespace App\Policies;

/** Akses baca SupervisiInstrumen (Fase 9); penulisan selalu lewat Action. */
final class SupervisiInstrumenPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['kinerja.supervisi', 'kinerja.view']];
    }
}
