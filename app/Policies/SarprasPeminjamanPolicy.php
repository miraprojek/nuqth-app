<?php

namespace App\Policies;

/** Akses baca SarprasPeminjaman (Fase 8); penulisan selalu lewat Action. */
final class SarprasPeminjamanPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['sarpras.view', 'sarpras.pinjam', 'sarpras.kelola']];
    }
}
