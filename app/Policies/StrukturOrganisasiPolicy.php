<?php

namespace App\Policies;

/** Akses baca StrukturOrganisasi (Fase 9); penulisan selalu lewat Action. */
final class StrukturOrganisasiPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['mutu.view', 'mutu.kelola']];
    }
}
