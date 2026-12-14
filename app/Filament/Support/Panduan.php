<?php

namespace App\Filament\Support;

use App\Filament\Pages\AbsenKelas;
use App\Filament\Pages\AbsenSaya;
use App\Filament\Pages\PusatImpor;
use App\Filament\Resources\AbsensiWajah\AbsensiWajahResource;
use App\Filament\Resources\IzinSantri\IzinSantriResource;
use App\Filament\Resources\JurnalMengajar\JurnalMengajarResource;
use App\Filament\Resources\KartuRfid\KartuRfidResource;
use App\Filament\Resources\PerangkatAbsen\PerangkatAbsenResource;
use Illuminate\Contracts\View\View;

/**
 * Tombol "Panduan & Contoh" per halaman (SPEC §15A.6 butir 1).
 * Tombol hanya tampil bila halaman punya isi panduan — tidak ada panel kosong.
 * Isi panduan halaman lain menyusul di Fase 13 (dokumentasi pengguna).
 */
final class Panduan
{
    /** @var array<class-string, array{judul: string, view: string}> */
    private const PETA = [
        AbsenSaya::class => ['judul' => 'Absen Saya', 'view' => 'panduan.absen-saya'],
        AbsenKelas::class => ['judul' => 'Mengabsen kelas', 'view' => 'panduan.absen-kelas'],
        IzinSantriResource::class => ['judul' => 'Izin keluar/masuk', 'view' => 'panduan.izin-santri'],
        JurnalMengajarResource::class => ['judul' => 'Jurnal mengajar', 'view' => 'panduan.jurnal-mengajar'],
        AbsensiWajahResource::class => ['judul' => 'Antrean absen wajah & lokasi', 'view' => 'panduan.antrean-absen-lokasi'],
        PerangkatAbsenResource::class => ['judul' => 'Perangkat absen & kiosk', 'view' => 'panduan.perangkat-absen'],
        KartuRfidResource::class => ['judul' => 'Kartu RFID', 'view' => 'panduan.kartu-rfid'],
        PusatImpor::class => ['judul' => 'Pusat Impor Data', 'view' => 'panduan.pusat-impor'],
    ];

    /**
     * @param  array<string>  $scopes  render-hook scopes halaman (kelas Page, dan kelas Resource bila ada)
     * @return array{judul: string, view: string}|null
     */
    public static function untuk(array $scopes): ?array
    {
        foreach ($scopes as $scope) {
            if (isset(self::PETA[$scope]) && view()->exists(self::PETA[$scope]['view'])) {
                return self::PETA[$scope];
            }
        }

        return null;
    }

    /** @param  array<string>  $scopes */
    public static function tombol(array $scopes): string
    {
        $panduan = self::untuk($scopes);

        if ($panduan === null) {
            return '';
        }

        /** @var View $view */
        $view = view('filament.panduan.tombol', $panduan);

        return $view->render();
    }
}
