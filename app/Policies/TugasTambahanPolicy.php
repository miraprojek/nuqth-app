<?php

namespace App\Policies;

/** Akses baca TugasTambahan (Fase 9); penulisan selalu lewat Action. */
final class TugasTambahanPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['kinerja.tugas', 'kinerja.view']];
    }
}
