<?php

namespace App\Policies;

use App\Models\User;

/** Akses baca layar Skl (Fase 4). Penulisan lewat Action; tombol tambah/ubah memeriksa izin kelola. */
final class SklPolicy extends BerbasisIzin
{
    protected function modul(): string
    {
        return 'skl';
    }

    public function create(User $user): bool
    {
        return $this->boleh($user, 'terbitkan');
    }

    public function update(User $user): bool
    {
        return $this->create($user);
    }

    public function delete(User $user): bool
    {
        return $this->create($user);
    }
}
