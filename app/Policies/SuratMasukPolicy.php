<?php

namespace App\Policies;

/** Akses baca SuratMasuk (Fase 8); penulisan selalu lewat Action. */
final class SuratMasukPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['surat.view', 'surat.masuk', 'surat.disposisi']];
    }
}
