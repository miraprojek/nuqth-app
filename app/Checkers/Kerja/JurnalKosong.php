<?php

namespace App\Checkers\Kerja;

use App\Agent\Actor;
use App\Enums\Lampu;
use App\Filament\Pages\AbsenSaya;
use App\Queries\HariEfektif;
use App\Queries\SesiMengajar;
use Illuminate\Support\Carbon;

/**
 * Sesi yang sudah lewat dalam `kinerja.hari_jurnal` hari terakhir (hari efektif) tanpa jurnal mengajar.
 * Sesi hari ini dihitung bila jam pelajarannya sudah selesai.
 */
final class JurnalKosong extends CheckerDasar
{
    public function key(): string
    {
        return 'jurnal_kosong';
    }

    public function title(): string
    {
        return 'Jurnal mengajar belum diisi';
    }

    public function severity(): Lampu
    {
        return Lampu::Kuning;
    }

    protected function izin(): array
    {
        return ['jurnal.isi'];
    }

    public function roles(): array
    {
        return ['ustadz', 'wali_kelas'];
    }

    public function pemicu(): array
    {
        return ['absensi.isi_jurnal_mengajar', 'absensi.tugaskan_pengganti'];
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

        $hariMundur = max(1, (int) pengaturan('kinerja.hari_jurnal', 7));
        $sesi = app(SesiMengajar::class);
        $hari = app(HariEfektif::class);
        $sekarang = Carbon::now();
        $efektif = [];
        $jumlah = 0;

        for ($i = 0; $i < $hariMundur; $i++) {
            $tanggal = Carbon::today()->subDays($i);

            $jumlah += $sesi->untukPegawai($pegawai, $tanggal)
                ->filter(function (array $s) use ($tanggal, $sekarang, $hari, &$efektif, $i): bool {
                    $unit = $s['jadwal']->kelas->unit_id;
                    $kunci = $tanggal->toDateString().'#'.$unit;

                    return $s['digantikan'] === null
                        && ! $s['jurnal']
                        && ($i > 0 || $s['jadwal']->jamPelajaran->selesai <= $sekarang->format('H:i:s'))
                        && ($efektif[$kunci] ??= $hari->isEfektif($tanggal, $unit));
                })
                ->count();
        }

        return $jumlah;
    }
}
