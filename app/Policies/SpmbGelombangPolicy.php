<?php

namespace App\Policies;

/** Akses baca SPMB (Fase 10); penulisan selalu lewat Action App\Actions\Spmb. */
final class SpmbGelombangPolicy extends BerbasisPeta
{
    protected function peta(): array
    {
        return ['view' => ['spmb.view', 'spmb.kelola', 'spmb.verifikasi', 'spmb.seleksi', 'spmb.tetapkan', 'spmb.daftar_ulang']];
    }
}
