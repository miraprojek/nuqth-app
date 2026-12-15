<?php

namespace App\Policies;

/** Akses baca NotifikasiJenis (Fase 8); penulisan selalu lewat Action. */
final class NotifikasiJenisPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['notifikasi.view', 'notifikasi.kelola']];
    }
}
