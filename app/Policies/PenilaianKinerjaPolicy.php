<?php

namespace App\Policies;

/** Akses baca PenilaianKinerja (Fase 9); penulisan selalu lewat Action. */
final class PenilaianKinerjaPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['kinerja.pkg', 'kinerja.view']];
    }
}
