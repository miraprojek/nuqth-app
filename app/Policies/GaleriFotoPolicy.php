<?php

namespace App\Policies;

/** Akses baca foto pendukung galeri (Fase 10); penulisan selalu lewat Action App\Actions\Cms. */
final class GaleriFotoPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['cms.view', 'cms.kelola']];
    }
}
