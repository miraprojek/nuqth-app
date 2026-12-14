<?php

namespace App\Policies;

use App\Models\User;

/** Kartu RFID; didaftarkan/diblokir lewat Action. */
final class KartuRfidPolicy extends BerbasisIzin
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
