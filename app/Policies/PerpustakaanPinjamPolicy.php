<?php

namespace App\Policies;

/** Akses baca PerpustakaanPinjam (Fase 8); penulisan selalu lewat Action. */
final class PerpustakaanPinjamPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['perpustakaan.sirkulasi', 'perpustakaan.kelola']];
    }
}
