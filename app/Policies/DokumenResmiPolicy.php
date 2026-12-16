<?php

namespace App\Policies;

/** Akses baca DokumenResmi (Fase 9); penulisan selalu lewat Action. */
final class DokumenResmiPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['mutu.view', 'mutu.dokumen']];
    }
}
