<?php

namespace App\Checkers\Kerja;

use App\Agent\Actor;
use App\Enums\Lampu;
use App\Filament\Pages\AbsenSaya;
use App\Queries\HariEfektif;
use App\Queries\SesiMengajar;
use Illuminate\Support\Carbon;

/** Sesi mengajar hari ini yang jamnya sudah mulai tetapi belum diabsen (dasbor ustadz, SPEC §8.1). */
final class SesiBelumDiabsen extends CheckerDasar
{
    public function key(): string
    {
        return 'sesi_belum_diabsen';
    }

    public function title(): string
    {
        return 'Sesi mengajar hari ini belum diabsen';
    }

    public function severity(): Lampu
    {
        return Lampu::Kuning;
    }

    protected function izin(): array
    {
        return ['absensi.catat_sesi'];
    }

    public function roles(): array
    {
        return ['ustadz', 'wali_kelas'];
    }

    public function pemicu(): array
    {
        return ['absensi.catat_absensi_sesi', 'absensi.scan_kartu_sesi', 'absensi.tugaskan_pengganti'];
    }

    public function url(): string
    {
        return AbsenSaya::getUrl();
    }

    public function count(Actor $actor): int
    {
        $pegawai = self::pegawaiId($actor);

        if ($pegawai === null) {
            return 0;
        }

        $sekarang = Carbon::now();
        $hari = app(HariEfektif::class);
        $efektif = [];

        return app(SesiMengajar::class)->untukPegawai($pegawai, Carbon::today())
            ->filter(function (array $s) use ($sekarang, $hari, &$efektif): bool {
                $unit = $s['jadwal']->kelas->unit_id;

                return $s['digantikan'] === null
                    && $s['tercatat'] === 0
                    && $s['jumlah_santri'] > 0
                    && $s['jadwal']->jamPelajaran->mulai <= $sekarang->format('H:i:s')
                    && ($efektif[$unit] ??= $hari->isEfektif($sekarang, $unit));
            })
            ->count();
    }
}
