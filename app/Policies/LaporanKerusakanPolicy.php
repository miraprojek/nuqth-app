<?php

namespace App\Policies;

/** Akses baca LaporanKerusakan (Fase 8); penulisan selalu lewat Action. */
final class LaporanKerusakanPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['sarpras.view', 'sarpras.kelola']];
    }
}
