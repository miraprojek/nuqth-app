<?php

namespace App\Policies;

/** Akses baca Disposisi (Fase 8); penulisan selalu lewat Action. */
final class DisposisiPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['surat.view', 'surat.disposisi', 'surat.masuk']];
    }
}
