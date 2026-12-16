<?php

namespace App\Checkers\Kerja;

use App\Agent\Actor;
use App\Enums\Lampu;
use Illuminate\Support\Facades\DB;

/**
 * Pendaftar SPMB yang belum diverifikasi. Modul SPMB dibangun di fase berikutnya: checker ini tersembunyi
 * sampai tabel `spmb_pendaftar` ada, lalu otomatis aktif tanpa perubahan kode dasbor.
 */
final class PendaftarSpmbBelumDiverifikasi extends CheckerDasar
{
    public function key(): string
    {
        return 'spmb_pendaftar';
    }

    public function title(): string
    {
        return 'Pendaftar SPMB belum diverifikasi';
    }

    public function severity(): Lampu
    {
        return Lampu::Kuning;
    }

    protected function izin(): array
    {
        return ['spmb.verifikasi', 'spmb.view'];
    }

    protected function modul(): string
    {
        return 'spmb';
    }

    protected function tabel(): string
    {
        return 'spmb_pendaftar';
    }

    public function roles(): array
    {
        return ['admin_unit'];
    }

    public function pemicu(): array
    {
        return ['spmb.'];
    }

    public function url(): ?string
    {
        return null;
    }

    public function count(Actor $actor): int
    {
        return DB::table('spmb_pendaftar')->where('status', 'baru')->count();
    }
}
