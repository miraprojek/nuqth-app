<?php

namespace App\Policies;

/** Akses baca Tiket (Fase 8); penulisan selalu lewat Action. */
final class TiketPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['tiket.view', 'tiket.ajukan', 'tiket.tangani']];
    }
}
