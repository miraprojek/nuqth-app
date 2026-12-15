<?php

namespace App\Policies;

/** Akses baca PesanThread (Fase 8); penulisan selalu lewat Action. */
final class PesanThreadPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['pesan.kirim', 'pesan.grup', 'pesan.moderasi']];
    }
}
