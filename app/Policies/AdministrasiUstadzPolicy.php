<?php

namespace App\Policies;

/** Akses baca AdministrasiUstadz (Fase 9); penulisan selalu lewat Action. */
final class AdministrasiUstadzPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['kinerja.verifikasi', 'kinerja.view', 'kinerja.mandiri']];
    }
}
