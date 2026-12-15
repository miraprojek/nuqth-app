<?php

namespace App\Policies;

/** Akses baca PerpustakaanBuku (Fase 8); penulisan selalu lewat Action. */
final class PerpustakaanBukuPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['perpustakaan.view', 'perpustakaan.sirkulasi', 'perpustakaan.kelola']];
    }
}
