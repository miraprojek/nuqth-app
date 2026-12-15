<?php

namespace App\Policies;

use App\Models\User;

final class LaporanKeamananKelasPolicy extends BerbasisIzin
{
    protected function modul(): string
    {
        return 'keamanan_kelas';
    }

    public function viewAny(User $user): bool
    {
        return $this->boleh($user, 'view') || $this->boleh($user, 'lapor');
    }

    public function create(User $user): bool
    {
        return $this->boleh($user, 'lapor');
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
