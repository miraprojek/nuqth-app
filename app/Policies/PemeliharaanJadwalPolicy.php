<?php

namespace App\Policies;

/** Akses baca PemeliharaanJadwal (Fase 8); penulisan selalu lewat Action. */
final class PemeliharaanJadwalPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['sarpras.view', 'sarpras.kelola']];
    }
}
