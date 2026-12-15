<?php

namespace App\Policies;

use App\Models\User;

/** Akses baca layar Tugas (Fase 4). Penulisan lewat Action; tombol tambah/ubah memeriksa izin kelola. */
final class TugasPolicy extends BerbasisIzin
{
    protected function modul(): string
    {
        return 'tugas';
    }

    public function create(User $user): bool
    {
        return $this->boleh($user, 'kelola');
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
