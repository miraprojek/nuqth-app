<?php

namespace App\Policies;

/** Akses baca masa khidmat (Tahap 12G-1); penulisan selalu lewat Action. */
final class MasaKhidmatPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['organisasi.kelola', 'organisasi.tugaskan', 'mutu.view']];
    }
}
