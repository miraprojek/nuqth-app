<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\AbsenSaya;
use App\Filament\Pages\KelasKosongPengganti;
use App\Filament\Pages\Keuangan\PapanKendaliKeuangan;
use App\Filament\Pages\LaporanKehadiranPage;
use App\Filament\Pages\Mutu\RaporPondokPage;
use App\Filament\Resources\AbsensiWajah\AbsensiWajahResource;
use App\Filament\Resources\IzinSantri\IzinSantriResource;
use App\Filament\Resources\Santri\SantriResource;
use Filament\Widgets\Widget;

/**
 * Hero "Ringkasan" (Zona Showcase §15A.8): salam, identitas pondok, tanggal, dan pintasan
 * ke halaman yang boleh dibuka. Tidak menghitung metrik — dasbor per peran ada di halaman Ringkasan (Fase 9).
 */
class RingkasanHero extends Widget
{
    protected string $view = 'filament.widgets.ringkasan-hero';

    protected static ?int $sort = -10;

    protected int|string|array $columnSpan = 'full';

    /** @return list<array{label: string, ket: string, url: string, ikon: string}> */
    public function pintasan(): array
    {
        $santri = mb_strtolower(istilah('santri'));

        $calon = [
            [AbsenSaya::canAccess(), fn (): string => AbsenSaya::getUrl(), 'Absen Saya', 'Sesi mengajar hari ini', 'absen'],
            [KelasKosongPengganti::canAccess(), fn (): string => KelasKosongPengganti::getUrl(), 'Kelas Kosong', 'Pantau & tugaskan pengganti', 'kelas'],
            [AbsensiWajahResource::canViewAny(), fn (): string => AbsensiWajahResource::getUrl('index'), 'Antrean Absen Lokasi', 'Setujui atau tolak', 'lokasi'],
            [IzinSantriResource::canViewAny(), fn (): string => IzinSantriResource::getUrl('index'), 'Izin Keluar/Masuk', 'Surat izin '.$santri, 'izin'],
            [LaporanKehadiranPage::canAccess(), fn (): string => LaporanKehadiranPage::getUrl(), 'Laporan Kehadiran', 'Per kelas & per '.$santri, 'laporan'],
            [SantriResource::canViewAny(), fn (): string => SantriResource::getUrl('index'), 'Data '.istilah('santri'), 'Biodata & kartu', 'santri'],
            [RaporPondokPage::canAccess(), fn (): string => RaporPondokPage::getUrl(), 'Rapor Pondok', '8 indikator kesehatan', 'laporan'],
            [PapanKendaliKeuangan::canAccess(), fn (): string => PapanKendaliKeuangan::getUrl(), 'Papan Kendali', 'Integritas pembukuan', 'laporan'],
        ];

        $hasil = [];

        foreach ($calon as [$boleh, $url, $label, $ket, $ikon]) {
            if ($boleh) {
                $hasil[] = ['label' => $label, 'ket' => $ket, 'url' => $url(), 'ikon' => $ikon];
            }
        }

        return array_slice($hasil, 0, 4);
    }

    public function salam(): string
    {
        $jam = (int) now()->format('G');

        return match (true) {
            $jam < 11 => 'Selamat pagi',
            $jam < 15 => 'Selamat siang',
            $jam < 18 => 'Selamat sore',
            default => 'Selamat malam',
        };
    }
}
