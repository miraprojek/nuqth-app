<?php

namespace App\Policies;

use App\Agent\Actor;
use App\Models\User;
use App\Support\AksesAkun;

final class UserPolicy extends BerbasisIzin
{
    protected function modul(): string
    {
        return 'akun';
    }

    public function view(User $user, ?User $target = null): bool
    {
        return $this->boleh($user, 'view') && ($target === null || $this->kelola($user, $target) || $user->is($target));
    }

    public function update(User $user, ?User $target = null): bool
    {
        return $this->boleh($user, 'update') && ($target === null || $this->kelola($user, $target));
    }

    public function delete(User $user): bool
    {
        return false; // akun tidak dihapus, hanya dinonaktifkan
    }

    private function kelola(User $user, User $target): bool
    {
        return AksesAkun::bolehKelola(Actor::fromUser($user), $target);
    }
}
