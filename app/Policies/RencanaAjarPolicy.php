<?php

namespace App\Policies;

use App\Models\User;

final class RencanaAjarPolicy extends BerbasisIzin
{
    protected function modul(): string
    {
        return 'rencana_ajar';
    }

    public function create(User $user): bool
    {
        return $this->boleh($user, 'buat');
    }

    /** Kepemilikan & status diperiksa Action SimpanRencanaAjar. */
    public function update(User $user): bool
    {
        return $this->boleh($user, 'buat');
    }

    public function delete(User $user): bool
    {
        return false;
    }
}
