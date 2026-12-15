<?php

namespace App\Policies;

use App\Models\User;

final class IzinSantriPolicy extends BerbasisIzin
{
    protected function modul(): string
    {
        return 'izin_santri';
    }

    /** Izin tidak diedit; perubahan status lewat tombol keputusan/gerbang. */
    public function update(User $user): bool
    {
        return false;
    }

    public function delete(User $user): bool
    {
        return false;
    }
}
