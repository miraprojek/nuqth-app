<?php

namespace App\Policies;

use App\Models\User;

/** Riwayat persetujuan data wali (UU PDP). */
final class PersetujuanDataPolicy extends BerbasisIzin
{
    protected function modul(): string
    {
        return 'persetujuan_data';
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
