<?php

namespace App\Policies;

/** Akses baca SuratKeluar (Fase 8); penulisan selalu lewat Action. */
final class SuratKeluarPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['surat.view', 'surat.keluar']];
    }
}
