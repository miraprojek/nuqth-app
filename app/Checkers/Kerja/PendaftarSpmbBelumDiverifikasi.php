<?php

namespace App\Checkers\Kerja;

use App\Agent\Actor;
use App\Enums\Lampu;
use App\Filament\Resources\SpmbPendaftar\SpmbPendaftarResource;
use App\Support\AksesUnit;
use Illuminate\Support\Facades\DB;

/**
 * Pendaftar SPMB berstatus baru (menunggu verifikasi berkas), dalam cakupan unit pengguna. Tersembunyi bila
 * tabel `spmb_pendaftar` belum ada / modul SPMB nonaktif.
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

    public function url(): string
    {
        return SpmbPendaftarResource::getUrl();
    }

    public function count(Actor $actor): int
    {
        $unit = AksesUnit::ids($actor);

        return DB::table('spmb_pendaftar')->whereNull('deleted_at')->where('status', 'baru')
            ->when($unit !== null, fn ($q) => $q->whereIn('unit_id', $unit))->count();
    }
}
