<?php

namespace App\Policies;

/** Akses baca Galeri Pondok (Fase 10); penulisan selalu lewat Action App\Actions\Cms. */
final class GaleriPondokPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['cms.view', 'cms.kelola']];
    }
}
