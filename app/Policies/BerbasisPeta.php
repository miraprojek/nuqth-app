<?php

namespace App\Policies;

use App\Models\User;

/**
 * Policy Filament berbasis peta kemampuan → izin (Fase 5). Kemampuan yang tidak dipetakan = ditolak.
 * Penulisan tetap lewat Action; Super Admin lolos lewat Gate::before.
 */
abstract class BerbasisPeta
{
    /** @return array<string, string|list<string>> kemampuan (viewAny|view|create|update|delete) → izin (salah satu cukup) */
    abstract protected function peta(): array;

    protected function boleh(User $user, string $kemampuan): bool
    {
        if (! $user->isActive()) {
            return false;
        }

        foreach ((array) ($this->peta()[$kemampuan] ?? []) as $izin) {
            if ($user->checkPermissionTo($izin)) {
                return true;
            }
        }

        return false;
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
        return false;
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
