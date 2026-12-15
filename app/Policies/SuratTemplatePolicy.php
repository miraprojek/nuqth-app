<?php

namespace App\Policies;

/** Akses baca SuratTemplate (Fase 8); penulisan selalu lewat Action. */
final class SuratTemplatePolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['surat.template', 'surat.keluar']];
    }
}
