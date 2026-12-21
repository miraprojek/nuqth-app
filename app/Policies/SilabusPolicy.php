<?php

namespace App\Policies;

use App\Models\User;

final class SilabusPolicy extends BerbasisIzin
{
    protected function modul(): string
    {
        return 'silabus';
    }

    public function create(User $user): bool
    {
        return $this->boleh($user, 'kelola');
    }

    public function update(User $user): bool
    {
        return $this->boleh($user, 'kelola');
    }

    public function delete(User $user): bool
    {
        return false;
    }
}
