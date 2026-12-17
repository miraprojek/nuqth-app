<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\AbsenSaya;
use App\Filament\Pages\Agent\AntreanPersetujuanAgent;
use App\Filament\Pages\InputNilai;
use App\Filament\Pages\KelasKosongPengganti;
use App\Filament\Pages\Keuangan\PapanKendaliKeuangan;
use App\Filament\Pages\LaporanKehadiranPage;
use App\Filament\Pages\Mutu\RaporPondokPage;
use App\Filament\Pages\Pembinaan\SetoranHafalan;
use App\Filament\Resources\AbsensiWajah\AbsensiWajahResource;
use App\Filament\Resources\IzinSantri\IzinSantriResource;
use App\Filament\Resources\LaporanKerusakan\LaporanKerusakanResource;
use App\Filament\Resources\Santri\SantriResource;
use App\Filament\Resources\Tagihan\TagihanResource;
use Filament\Widgets\Widget;

/**
 * Akses Cepat "Ringkasan" (UI v2, SPEC v1.3 §15A.5): maksimal 8 ubin modul utama yang boleh dibuka pengguna.
 * HP: grid 4×2 tepat di bawah header melengkung; desktop: kartu "Akses cepat" di bento.
 * Tidak menghitung metrik — dasbor per peran ada di halaman Ringkasan (Fase 9).
 */
class RingkasanHero extends Widget
{
    protected string $view = 'filament.widgets.ringkasan-hero';

    protected static ?int $sort = -10;

    protected int|string|array $columnSpan = 'full';

    /** @return list<array{label: string, ket: string, url: string, ikon: string, aksen: bool}> */
    public function pintasan(): array
    {
        return self::daftarPintasan();
    }

    /**
     * Daftar pintasan berbasis izin (juga dipakai kapsul navigasi bawah sebagai pintasan peran pertama).
     *
     * @return list<array{label: string, ket: string, url: string, ikon: string, aksen: bool}>
     */
    public static function daftarPintasan(): array
    {
        return once(fn (): array => self::susunPintasan());
    }

    /** @return list<array{label: string, ket: string, url: string, ikon: string, aksen: bool}> */
    private static function susunPintasan(): array
    {
        $santri = mb_strtolower(istilah('santri'));

        // Urutan SPEC §15A.5: Presensi, Nilai, Tahfidz, Keuangan, Kesiswaan, Sarpras, (AI Agent — Fase 12), Rapor Mutu; lalu cadangan.
        $calon = [
            [AbsenSaya::canAccess(), fn (): string => AbsenSaya::getUrl(), 'Presensi', 'Sesi mengajar hari ini', 'absen', false],
            [! AbsenSaya::canAccess() && LaporanKehadiranPage::canAccess(), fn (): string => LaporanKehadiranPage::getUrl(), 'Presensi', 'Laporan kehadiran', 'absen', false],
            [InputNilai::canAccess(), fn (): string => InputNilai::getUrl(), 'Nilai', 'Input nilai mapel', 'nilai', false],
            [SetoranHafalan::canAccess(), fn (): string => SetoranHafalan::getUrl(), 'Tahfidz', 'Setoran hafalan', 'tahfidz', false],
            [TagihanResource::canViewAny(), fn (): string => TagihanResource::getUrl('index'), 'Keuangan', 'Tagihan & piutang', 'keuangan', false],
            [! TagihanResource::canViewAny() && PapanKendaliKeuangan::canAccess(), fn (): string => PapanKendaliKeuangan::getUrl(), 'Keuangan', 'Papan Kendali', 'keuangan', false],
            [SantriResource::canViewAny(), fn (): string => SantriResource::getUrl('index'), 'Kesiswaan', 'Data '.$santri, 'santri', false],
            [LaporanKerusakanResource::canViewAny(), fn (): string => LaporanKerusakanResource::getUrl('index'), 'Sarpras', 'Laporan kerusakan', 'sarpras', false],
            [AntreanPersetujuanAgent::canAccess(), fn (): string => AntreanPersetujuanAgent::getUrl(), 'AI Agent', 'Persetujuan & token', 'ai', true],
            [RaporPondokPage::canAccess(), fn (): string => RaporPondokPage::getUrl(), 'Rapor Mutu', '8 bidang kesehatan', 'mutu', true],
            // Cadangan bila ubin utama < 8.
            [IzinSantriResource::canViewAny(), fn (): string => IzinSantriResource::getUrl('index'), 'Izin', 'Keluar/masuk '.$santri, 'izin', false],
            [KelasKosongPengganti::canAccess(), fn (): string => KelasKosongPengganti::getUrl(), 'Kelas Kosong', 'Tugaskan pengganti', 'kelas', false],
            [AbsensiWajahResource::canViewAny(), fn (): string => AbsensiWajahResource::getUrl('index'), 'Absen Lokasi', 'Setujui atau tolak', 'lokasi', false],
            [AbsenSaya::canAccess() && LaporanKehadiranPage::canAccess(), fn (): string => LaporanKehadiranPage::getUrl(), 'Kehadiran', 'Per kelas & '.$santri, 'laporan', false],
            [TagihanResource::canViewAny() && PapanKendaliKeuangan::canAccess(), fn (): string => PapanKendaliKeuangan::getUrl(), 'Papan Kendali', 'Integritas pembukuan', 'laporan', false],
        ];

        $hasil = [];

        foreach ($calon as [$boleh, $url, $label, $ket, $ikon, $aksen]) {
            if ($boleh) {
                $hasil[] = ['label' => $label, 'ket' => $ket, 'url' => $url(), 'ikon' => $ikon, 'aksen' => $aksen];
            }
        }

        // Rapor Mutu (aksen Kuningan) selalu di ubin terakhir yang tampil.
        $utama = array_values(array_filter($hasil, fn (array $p): bool => ! $p['aksen']));
        $mutu = array_values(array_filter($hasil, fn (array $p): bool => $p['aksen']));

        return [...array_slice($utama, 0, 8 - count($mutu)), ...$mutu];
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
