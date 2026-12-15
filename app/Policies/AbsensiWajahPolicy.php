<?php

namespace App\Policies;

use App\Models\User;

/** Absen wajah & lokasi; keputusan lewat tombol (Action). */
final class AbsensiWajahPolicy extends BerbasisIzin
{
    protected function modul(): string
    {
        return 'absensi_wajah';
    }

    public function viewAny(User $user): bool
    {
        return $this->boleh($user, 'view') || $this->boleh($user, 'putuskan');
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
    }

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
