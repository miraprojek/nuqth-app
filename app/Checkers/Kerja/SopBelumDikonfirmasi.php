<?php

namespace App\Checkers\Kerja;

use App\Agent\Actor;
use App\Enums\Lampu;
use App\Filament\Pages\Organisasi\AmanahSaya;
use App\Queries\Organisasi\SopPegawai;

/** SOP yang ditujukan untuk pegawai ini dan belum ia nyatakan dibaca (D-222). */
final class SopBelumDikonfirmasi extends CheckerDasar
{
    public function key(): string
    {
        return 'sop_belum_dikonfirmasi';
    }

    public function title(): string
    {
        return 'SOP yang perlu Anda baca';
    }

    public function severity(): Lampu
    {
        return Lampu::Kuning;
    }

    protected function izin(): array
    {
        return ['organisasi.view'];
    }

    public function pemicu(): array
    {
        return ['mutu.konfirmasi_sop', 'mutu.terbitkan_versi_sop', 'mutu.simpan_sop', 'mutu.cabut_sop', 'organisasi.'];
    }

    public function url(): string
    {
        return AmanahSaya::getUrl();
    }

    public function count(Actor $actor): int
    {
        $p = SopPegawai::milik($actor->userId);

        return $p === null ? 0 : SopPegawai::belum($p)->count();
    }
}
