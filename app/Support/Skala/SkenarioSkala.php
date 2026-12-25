<?php

namespace App\Support\Skala;

use App\Filament\Pages\AbsenKelas;
use App\Filament\Pages\AnalitikHasilBelajar;
use App\Filament\Pages\Keuangan\KasirKoperasi;
use App\Filament\Pages\Keuangan\LaporanKeuangan;
use App\Filament\Pages\Keuangan\PapanKendaliKeuangan;
use App\Filament\Pages\Ringkasan;
use App\Filament\Resources\Pembayaran\PembayaranResource;
use App\Filament\Resources\Penjualan\PenjualanResource;
use App\Filament\Resources\Santri\SantriResource;
use App\Filament\Resources\Tagihan\TagihanResource;
use Illuminate\Support\Facades\DB;

/**
 * Halaman yang diukur `skala:ukur` (SPEC §15): email akun demo, alamat, target p95 (ms), dan apakah cache dikosongkan
 * sebelum setiap ulangan (`dingin`). `daftar` = tabel yang diukur pada 10 dan 50 baris; jumlah kuerinya harus sama.
 */
final class SkenarioSkala
{
    /**
     * @return array<string, array{judul: string, email: string, url: string, target: int, dingin?: bool, daftar?: bool}>
     */
    public static function semua(): array
    {
        $jadwal = (int) DB::table('jadwal')->max('id');
        $hari = (string) DB::table('absensi_sesi')->where('jadwal_id', $jadwal)->max('tanggal');
        $admin = 'admin@nuqth.test';
        $bendahara = 'bendahara@nuqth.test';
        $wali = 'wali-santri@nuqth.test';
        $url = fn (string $kelas, array $isi = []): string => $kelas::getUrl(parameters: $isi, panel: 'admin');

        return [
            'dasbor' => ['judul' => 'Dasbor mudir (cache)', 'email' => 'mudir@nuqth.test', 'url' => $url(Ringkasan::class), 'target' => 1000],
            'dasbor-dingin' => ['judul' => 'Dasbor mudir (tanpa cache)', 'email' => 'mudir@nuqth.test', 'url' => $url(Ringkasan::class), 'target' => 1500, 'dingin' => true],
            'santri' => ['judul' => 'Daftar santri', 'email' => $admin, 'url' => $url(SantriResource::class), 'target' => 1500, 'daftar' => true],
            'santri-cari' => ['judul' => 'Cari santri', 'email' => $admin, 'url' => $url(SantriResource::class, ['search' => 'Fatimah Hidayat']), 'target' => 1500],
            'tagihan' => ['judul' => 'Daftar tagihan', 'email' => $bendahara, 'url' => $url(TagihanResource::class), 'target' => 1500, 'daftar' => true],
            'tagihan-cari' => ['judul' => 'Cari tagihan', 'email' => $bendahara, 'url' => $url(TagihanResource::class, ['search' => 'Fatimah Hidayat']), 'target' => 1500],
            'pembayaran' => ['judul' => 'Daftar pembayaran', 'email' => $bendahara, 'url' => $url(PembayaranResource::class), 'target' => 1500, 'daftar' => true],
            'penjualan' => ['judul' => 'Daftar penjualan koperasi', 'email' => $bendahara, 'url' => $url(PenjualanResource::class), 'target' => 1500, 'daftar' => true],
            'kasir' => ['judul' => 'Kasir koperasi', 'email' => 'kasir-koperasi@nuqth.test', 'url' => $url(KasirKoperasi::class), 'target' => 1500],
            'absen-kelas' => ['judul' => 'Absen satu kelas', 'email' => $admin, 'url' => $url(AbsenKelas::class, ['jadwal' => $jadwal, 'tanggal' => $hari]), 'target' => 1500],
            'portal' => ['judul' => 'Portal wali: beranda', 'email' => $wali, 'url' => url('/portal'), 'target' => 1500],
            'portal-tagihan' => ['judul' => 'Portal wali: tagihan', 'email' => $wali, 'url' => route('portal.tagihan'), 'target' => 1500],
            'laporan-keuangan' => ['judul' => 'Laporan keuangan', 'email' => $bendahara, 'url' => $url(LaporanKeuangan::class), 'target' => 1500],
            'papan-kendali' => ['judul' => 'Papan Kendali (tanpa cache)', 'email' => $bendahara, 'url' => $url(PapanKendaliKeuangan::class), 'target' => 1500, 'dingin' => true],
            'analitik' => ['judul' => 'Analitik hasil belajar (tanpa cache)', 'email' => $admin, 'url' => $url(AnalitikHasilBelajar::class), 'target' => 1500, 'dingin' => true],
            'analitik-cache' => ['judul' => 'Analitik hasil belajar (cache)', 'email' => $admin, 'url' => $url(AnalitikHasilBelajar::class), 'target' => 1500],
        ];
    }

    /**
     * Persentil peringkat terdekat: nilai yang benar-benar terukur, bukan hasil interpolasi.
     *
     * @param  non-empty-list<float>  $ms
     */
    public static function persentil(array $ms, int $p): float
    {
        sort($ms);

        return $ms[max(0, (int) ceil($p / 100 * count($ms)) - 1)];
    }
}
