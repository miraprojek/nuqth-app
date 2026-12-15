<?php

namespace App\Policies;

/** Akses baca PerpustakaanEksemplar (Fase 8); penulisan selalu lewat Action. */
final class PerpustakaanEksemplarPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['perpustakaan.sirkulasi', 'perpustakaan.kelola']];
    }
}
