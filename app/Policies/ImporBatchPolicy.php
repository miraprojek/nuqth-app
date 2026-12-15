<?php

namespace App\Policies;

use App\Models\User;

/** Riwayat impor hanya-baca; impor dijalankan dari halaman Pusat Impor (`impor.run`). */
final class ImporBatchPolicy extends BerbasisIzin
{
    protected function modul(): string
    {
        return 'impor';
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
