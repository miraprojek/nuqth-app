<?php

namespace App\Policies;

use App\Models\User;

/** Akses baca layar Rapor (Fase 4). Penulisan lewat Action; tombol tambah/ubah memeriksa izin kelola. */
final class RaporPolicy extends BerbasisIzin
{
    protected function modul(): string
    {
        return 'rapor';
    }

    public function create(User $user): bool
    {
        return $this->boleh($user, 'wali_kelas');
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
