<?php

namespace App\Policies;

use App\Models\User;

/** Akses baca layar Soal (Fase 4). Penulisan lewat Action; tombol tambah/ubah memeriksa izin kelola. */
final class SoalPolicy extends BerbasisIzin
{
    protected function modul(): string
    {
        return 'bank_soal';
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
