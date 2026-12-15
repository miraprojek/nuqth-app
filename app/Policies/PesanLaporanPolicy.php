<?php

namespace App\Policies;

/** Akses baca PesanLaporan (Fase 8); penulisan selalu lewat Action. */
final class PesanLaporanPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['pesan.moderasi']];
    }
}
