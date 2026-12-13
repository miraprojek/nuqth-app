<?php

namespace App\Policies;

use App\Models\User;

final class AuditLogPolicy extends BerbasisIzin
{
    protected function modul(): string
    {
        return 'audit';
    }

    /** Audit log tidak bisa diubah dari UI (SPEC §14). */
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
