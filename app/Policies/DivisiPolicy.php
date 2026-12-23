<?php

namespace App\Policies;

/** Akses baca master divisi (Tahap 12G-1); penulisan selalu lewat Action. */
final class DivisiPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['organisasi.kelola', 'organisasi.tugaskan', 'mutu.view']];
    }
}
