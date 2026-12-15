<?php

namespace App\Policies;

use App\Models\User;

/** Riwayat tempel kartu (log, hanya baca). */
final class TempelRfidPolicy extends BerbasisIzin
{
    protected function modul(): string
    {
        return 'rfid';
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
