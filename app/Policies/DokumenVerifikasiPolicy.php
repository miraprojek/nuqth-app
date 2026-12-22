<?php

namespace App\Policies;

use App\Models\User;

/** Akses baca daftar kode verifikasi dokumen (Tahap 12D-1). Kode terbit lewat Action cetak; pencabutan lewat Action R2. */
final class DokumenVerifikasiPolicy extends BerbasisIzin
{
    protected function modul(): string
    {
        return 'verifikasi_dokumen';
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
