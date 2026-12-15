<?php

namespace App\Policies;

use App\Models\User;

final class JurnalMengajarPolicy extends BerbasisIzin
{
    protected function modul(): string
    {
        return 'jurnal';
    }

    /** Jurnal diisi dari layar absen kelas (AbsenKelas). */
    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user): bool
    {
        return false;
    }

    public function delete(User $user): bool
    {
        return false;
    }
}
