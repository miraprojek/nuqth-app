<?php

namespace App\Policies;

use App\Models\User;

/**
 * Policy Filament yang hanya membaca izin (`modul.aksi`). Penulisan tetap lewat Action.
 * Super Admin lolos lewat Gate::before (AppServiceProvider).
 */
abstract class BerbasisIzin
{
    abstract protected function modul(): string;

    protected function boleh(User $user, string $aksi): bool
    {
        return $user->isActive() && $user->checkPermissionTo("{$this->modul()}.{$aksi}");
    }

    public function viewAny(User $user): bool
    {
        return $this->boleh($user, 'view');
    }

    public function view(User $user): bool
    {
        return $this->boleh($user, 'view');
    }

    public function create(User $user): bool
    {
        return $this->boleh($user, 'create');
    }

    public function update(User $user): bool
    {
        return $this->boleh($user, 'update');
    }

    public function delete(User $user): bool
    {
        return $this->boleh($user, 'delete');
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user): bool
    {
        return false;
    }
}
