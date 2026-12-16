<?php

namespace App\Filament\Support;

use App\Filament\Pages\AbsenKelas;
use App\Filament\Pages\AbsenSaya;
use App\Filament\Pages\AbsenWajahSaya;
use App\Filament\Pages\DaftarWajah;
use App\Filament\Pages\Pembinaan\SetoranHafalan;
use App\Filament\Pages\Ringkasan;
use App\Filament\Resources\JurnalMengajar\JurnalMengajarResource;
use App\Filament\Widgets\RingkasanHero;
use App\Models\User;
use Illuminate\Contracts\View\View;

/**
 * Kapsul navigasi bawah gelap melayang (UI v2 — SPEC v1.3 §15A.5 B, D-113): maks. 5 item, tampil < 1024 px (CSS)
 * untuk SEMUA pengguna, kecuali di layar tugas fokus (Absen Kelas, kamera wajah, Daftar Wajah) agar tombol Simpan tidak tertutup.
 *  - Pengguna yang mengajar (boleh Absen Saya): Ringkasan · Absensi · Jurnal · Tahfidz/Wajah · Lainnya (seperti Fase 2–5).
 *  - Pengguna lain (cadangan): Ringkasan · Cari (pencarian global) · pintasan peran pertama · Notifikasi · Menu.
 * Item non-tautan berupa <button> dengan aria-label; aksinya di admin.js (nqBukaCari, nqBukaNotifikasi).
 */
final class NavigasiBawah
{
    /** @return list<array{jenis: string, label: string, url: ?string, ikon: string, aktif: bool, badge: ?int}> */
    public static function item(): array
    {
        $beranda = self::tautan('Ringkasan', Ringkasan::getUrl(), 'beranda', request()->routeIs(Ringkasan::getRouteName()));

        if (! AbsenSaya::canAccess()) {
            return self::cadangan($beranda);
        }

        $item = [$beranda, self::tautan('Absensi', AbsenSaya::getUrl(), 'absen', request()->routeIs(AbsenSaya::getRouteName()))];

        if (JurnalMengajarResource::canViewAny()) {
            $item[] = self::tautan('Jurnal', JurnalMengajarResource::getUrl('index'), 'jurnal', request()->routeIs(JurnalMengajarResource::getRouteBaseName().'.*'));
        }

        if (SetoranHafalan::canAccess()) {
            $item[] = self::tautan('Tahfidz', SetoranHafalan::getUrl(), 'tahfidz', request()->routeIs(SetoranHafalan::getRouteName()));
        }

        if (count($item) < 4 && AbsenWajahSaya::canAccess()) {
            $item[] = self::tautan('Wajah', AbsenWajahSaya::getUrl(), 'wajah', false);
        }

        $item[] = self::tombol('menu', 'Lainnya', 'lainnya');

        return $item;
    }

    public static function render(): string
    {
        if (! auth()->user() instanceof User) {
            return '';
        }

        foreach ([AbsenKelas::class, AbsenWajahSaya::class, DaftarWajah::class] as $fokus) {
            if (request()->routeIs($fokus::getRouteName())) {
                return '';
            }
        }

        /** @var View $view */
        $view = view('filament.navigasi-bawah', ['item' => self::item()]);

        return $view->render();
    }

    /**
     * @param  array{jenis: string, label: string, url: ?string, ikon: string, aktif: bool, badge: ?int}  $beranda
     * @return list<array{jenis: string, label: string, url: ?string, ikon: string, aktif: bool, badge: ?int}>
     */
    private static function cadangan(array $beranda): array
    {
        $item = [$beranda, self::tombol('cari', 'Cari', 'cari')];

        $pintasan = RingkasanHero::daftarPintasan()[0] ?? null;
        if ($pintasan !== null) {
            $item[] = self::tautan($pintasan['label'], $pintasan['url'], $pintasan['ikon'], url()->current() === strtok($pintasan['url'], '?'));
        }

        $user = auth()->user();
        $belumDibaca = $user instanceof User && filament()->hasDatabaseNotifications() ? $user->unreadNotifications()->count() : 0;
        $item[] = [...self::tombol('notifikasi', 'Notifikasi', 'notifikasi'), 'badge' => $belumDibaca > 0 ? $belumDibaca : null];
        $item[] = self::tombol('menu', 'Menu', 'lainnya');

        return $item;
    }

    /** @return array{jenis: string, label: string, url: ?string, ikon: string, aktif: bool, badge: ?int} */
    private static function tautan(string $label, string $url, string $ikon, bool $aktif): array
    {
        return ['jenis' => 'tautan', 'label' => $label, 'url' => $url, 'ikon' => $ikon, 'aktif' => $aktif, 'badge' => null];
    }

    /** @return array{jenis: string, label: string, url: ?string, ikon: string, aktif: bool, badge: ?int} */
    private static function tombol(string $jenis, string $label, string $ikon): array
    {
        return ['jenis' => $jenis, 'label' => $label, 'url' => null, 'ikon' => $ikon, 'aktif' => false, 'badge' => null];
    }
}
