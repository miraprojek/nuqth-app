<?php

namespace App\Policies;

/** Akses baca penugasan pengurus (Tahap 12G-1); penulisan selalu lewat Action. */
final class PenugasanPengurusPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['organisasi.kelola', 'organisasi.tugaskan', 'mutu.view']];
    }
}
