<?php

namespace App\Policies;

/** Akses baca PortofolioPegawai (Fase 9); penulisan selalu lewat Action. */
final class PortofolioPegawaiPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['kinerja.view', 'kinerja.mandiri', 'kinerja.verifikasi']];
    }
}
