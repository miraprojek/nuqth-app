<?php

namespace App\Policies;

use App\Models\User;
use App\Support\AksesKelas;

/** Santri: `santri.view` (semua di unit) atau `santri.view_kelas` (kelas yang diampu, AksesKelas). */
final class SantriPolicy extends BerbasisIzin
{
    protected function modul(): string
    {
        return 'santri';
    }

    public function viewAny(User $user): bool
    {
        return $this->boleh($user, 'view') || $this->boleh($user, 'view_kelas');
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
    }
}
