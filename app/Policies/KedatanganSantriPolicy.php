<?php

namespace App\Policies;

use App\Models\User;

/** Kedatangan santri setelah libur. */
final class KedatanganSantriPolicy extends BerbasisIzin
{
    protected function modul(): string
    {
        return 'kedatangan';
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
