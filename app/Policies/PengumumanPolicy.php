<?php

namespace App\Policies;

/** Akses baca Pengumuman (Fase 8); penulisan selalu lewat Action. */
final class PengumumanPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['pengumuman.view', 'pengumuman.create', 'pengumuman.publish']];
    }
}
