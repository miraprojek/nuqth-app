<?php

namespace App\Policies;

use App\Models\User;

/** Perangkat absen; dibuat/diubah lewat Action (R3). */
final class PerangkatAbsenPolicy extends BerbasisIzin
{
    protected function modul(): string
    {
        return 'perangkat';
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
