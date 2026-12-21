<?php

namespace App\Policies;

use App\Models\User;

/** Bank soal CBT (Tahap 12C-1): izin sama dengan soal lama; pemilik & pengampu disaring global scope model dan Action. */
final class BankSoalPolicy extends BerbasisIzin
{
    protected function modul(): string
    {
        return 'bank_soal';
    }

    public function create(User $user): bool
    {
        return $this->boleh($user, 'kelola');
    }

    public function update(User $user): bool
    {
        return $this->create($user);
    }

    public function delete(User $user): bool
    {
        return $this->create($user);
    }
}
