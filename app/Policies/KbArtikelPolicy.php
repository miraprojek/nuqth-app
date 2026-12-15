<?php

namespace App\Policies;

/** Akses baca KbArtikel (Fase 8); penulisan selalu lewat Action. */
final class KbArtikelPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['tiket.view', 'tiket.ajukan', 'tiket.kb']];
    }
}
