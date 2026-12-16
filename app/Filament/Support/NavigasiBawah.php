<?php

namespace App\Filament\Support;

use App\Filament\Pages\AbsenKelas;
use App\Filament\Pages\AbsenSaya;
use App\Filament\Pages\AbsenWajahSaya;
use App\Filament\Pages\DaftarWajah;
use App\Filament\Pages\Pembinaan\SetoranHafalan;
use App\Filament\Pages\Ringkasan;
use App\Filament\Resources\JurnalMengajar\JurnalMengajarResource;
use App\Models\User;
use Illuminate\Contracts\View\View;

/**
 * Bottom Navigation Bar untuk pengguna HP yang mengajar (SPEC §15A.5 B): maks. 5 item, tinggi 64 px.
 * Tampil hanya < 1024 px (CSS) dan hanya bagi yang boleh membuka Absen Saya.
 * Disembunyikan di layar tugas fokus (Absen Kelas, kamera wajah) agar tombol Simpan tidak tertutup.
 * Item "Tahfidz" (Fase 5) bagi pembimbing halaqah; bila ada, item "Wajah" digeser ke menu Lainnya (maks. 5 item).
 */
final class NavigasiBawah
{
    /** @return list<array{label: string, url: string, ikon: string, aktif: bool}> */
    public static function item(): array
    {
        $item = [[
            'label' => 'Ringkasan',
            'url' => Ringkasan::getUrl(),
            'ikon' => 'beranda',
            'aktif' => request()->routeIs(Ringkasan::getRouteName()),
        ], [
            'label' => 'Absensi',
            'url' => AbsenSaya::getUrl(),
            'ikon' => 'absen',
            'aktif' => request()->routeIs(AbsenSaya::getRouteName()),
        ]];

        if (JurnalMengajarResource::canViewAny()) {
            $item[] = [
                'label' => 'Jurnal',
                'url' => JurnalMengajarResource::getUrl('index'),
                'ikon' => 'jurnal',
                'aktif' => request()->routeIs(JurnalMengajarResource::getRouteBaseName().'.*'),
            ];
        }

        if (SetoranHafalan::canAccess()) {
            $item[] = [
                'label' => 'Tahfidz',
                'url' => SetoranHafalan::getUrl(),
                'ikon' => 'tahfidz',
                'aktif' => request()->routeIs(SetoranHafalan::getRouteName()),
            ];
        }

        if (count($item) < 4 && AbsenWajahSaya::canAccess()) {
            $item[] = [
                'label' => 'Wajah',
                'url' => AbsenWajahSaya::getUrl(),
                'ikon' => 'wajah',
                'aktif' => false,
            ];
        }

        return $item;
    }

    public static function render(): string
    {
        $user = auth()->user();

        if (! $user instanceof User || ! AbsenSaya::canAccess()) {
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
}
