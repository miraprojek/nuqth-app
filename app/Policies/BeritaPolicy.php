<?php

namespace App\Policies;

/** Akses baca Berita publik (Fase 10); penulisan selalu lewat Action App\Actions\Cms. */
final class BeritaPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['cms.view', 'cms.kelola']];
    }
}
