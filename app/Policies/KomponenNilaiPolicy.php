<?php

namespace App\Policies;

use App\Models\User;

/** Akses baca layar KomponenNilai (Fase 4). Penulisan lewat Action; tombol tambah/ubah memeriksa izin kelola. */
final class KomponenNilaiPolicy extends BerbasisIzin
{
    protected function modul(): string
    {
        return 'komponen_nilai';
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
