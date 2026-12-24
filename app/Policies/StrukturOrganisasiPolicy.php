<?php

namespace App\Policies;

/** Akses baca master jabatan (Tahap 12G-1); penulisan selalu lewat Action. */
final class StrukturOrganisasiPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['organisasi.kelola', 'organisasi.tugaskan', 'mutu.view']];
    }
}
