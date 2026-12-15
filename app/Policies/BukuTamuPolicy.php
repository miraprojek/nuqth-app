<?php

namespace App\Policies;

/** Akses baca BukuTamu (Fase 8); penulisan selalu lewat Action. */
final class BukuTamuPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['buku_tamu.view', 'buku_tamu.catat']];
    }
}
