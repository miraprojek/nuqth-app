<?php

namespace App\Policies;

use App\Models\User;

final class JadwalPiketPolicy extends BerbasisIzin
{
    protected function modul(): string
    {
        return 'piket';
    }

    public function create(User $user): bool
    {
        return $this->boleh($user, 'update');
    }

    public function delete(User $user): bool
    {
        return $this->boleh($user, 'update');
    }
}
