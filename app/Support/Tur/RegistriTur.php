<?php

namespace App\Support\Tur;

use App\Models\TurProgres;
use App\Models\User;
use App\Support\Peran;

/**
 * Registri skenario Tur Panduan Interaktif (Fase 12, D-129). Server memfilter skenario per peran & izin, lalu menyisipkan
 * JSON ke halaman (`#nq-tur-data`). Tiap langkah menunjuk `[data-nq-tur="target"]` (desktop) dan opsional `target_hp`
 * (< 1024 px); target yang tidak ada di layar dilewati mesin tur. Label peran/istilah diambil dari pengaturan.
 */
final class RegistriTur
{
    public const VERSI = 1;

    /**
     * Definisi mentah. `peran` = salah satu peran yang boleh; `izin` = izin yang wajib; `zona` = admin|portal.
     *
     * @return array<string, array{judul: string, ringkas: string, zona: string, peran: list<string>, izin?: string, url: string, langkah: list<array{target?: string, target_hp?: string, pilih?: string, judul: string, isi: string}>}>
     */
    public static function semua(): array
    {
        $santri = mb_strtolower(istilah('santri'));
        $wali = mb_strtolower(istilah('wali'));

        $shell = [
            ['target' => 'shell-tab', 'target_hp' => 'shell-navbawah', 'judul' => 'Pindah antarbagian',
                'isi' => 'Tab pil di atas (HP: kapsul di bawah) membuka lima bagian: Akademik, Pembinaan, Keuangan, SDM & Layanan, serta AI & Sistem.'],
            ['pilih' => '.fi-sidebar-nav', 'judul' => 'Rel menu', 'isi' => 'Ikon di sisi kiri membuka seluruh menu bagian itu. Arahkan kursor untuk melihat daftarnya.'],
            ['pilih' => '.fi-global-search-field', 'judul' => 'Cari apa saja', 'isi' => 'Tekan Ctrl+K (⌘K di Mac) untuk mencari '.$santri.', pegawai, tagihan, atau menu.'],
            ['target' => 'shell-panduan', 'target_hp' => 'shell-panduan', 'judul' => 'Panduan & Pemandu AI',
                'isi' => 'Bingung? Buka Panduan & Contoh. Di sana juga ada Tanya Pemandu AI dan tombol untuk mengulang tur ini.'],
        ];

        return [
            'admin_mudir' => [
                'judul' => 'Tur Pimpinan & Admin', 'ringkas' => 'Skor kesehatan, pekerjaan menunggu, persetujuan AI agent, dan navigasi.',
                'zona' => 'admin', 'peran' => [Peran::SUPER_ADMIN, 'mudir', 'admin_unit', 'wakil_kurikulum', 'wakil_kesiswaan', 'wakil_sarpras', 'wakil_humas'], 'url' => '/admin',
                'langkah' => [
                    ['target' => 'ringkasan-sapaan', 'judul' => 'Ringkasan hari ini', 'isi' => 'Sapaan, peran Anda, dan skor kesehatan pondok dari 8 bidang Rapor Mutu.'],
                    ['target' => 'ringkasan-kerja', 'judul' => 'Yang perlu Anda kerjakan', 'isi' => 'Lampu hijau/kuning/merah menunjukkan antrean yang menunggu Anda. Ketuk Buka untuk langsung ke datanya.'],
                    ['target' => 'ringkasan-agent', 'judul' => 'Persetujuan AI Agent', 'isi' => 'Tindakan berisiko (R2) yang diajukan AI agent menunggu keputusan Anda di sini. Agent tidak pernah menjalankannya sendiri.'],
                    ['target' => 'ringkasan-kpi', 'judul' => 'Angka utama', 'isi' => 'Jumlah '.$santri.', kehadiran, dan tunggakan. Ketuk kartu untuk rinciannya.'],
                    ['target' => 'ringkasan-akses', 'judul' => 'Akses cepat', 'isi' => 'Pintasan ke pekerjaan harian sesuai izin Anda.'],
                    ...$shell,
                ],
            ],
            'ustadz' => [
                'judul' => 'Tur Ustadz', 'ringkas' => 'Absen kelas, jurnal, nilai, dan setoran hafalan.',
                'zona' => 'admin', 'peran' => ['ustadz', 'wali_kelas', 'musyrif', 'konselor'], 'url' => '/admin',
                'langkah' => [
                    ['target' => 'ringkasan-sapaan', 'judul' => 'Selamat datang', 'isi' => 'Halaman ini merangkum tugas mengajar Anda hari ini.'],
                    ['target' => 'ringkasan-kerja', 'judul' => 'Yang perlu dikerjakan', 'isi' => 'Kelas yang belum diabsen, jurnal kosong, atau nilai yang belum final muncul di sini.'],
                    ['target' => 'ringkasan-akses', 'judul' => 'Presensi & nilai', 'isi' => 'Ketuk Presensi untuk mengabsen kelas berikutnya; satu kelas cukup kurang dari 30 detik.'],
                    ...$shell,
                ],
            ],
            'bendahara' => [
                'judul' => 'Tur Bendahara', 'ringkas' => 'Tagihan, bukti transfer, kas, dan papan kendali keuangan.',
                'zona' => 'admin', 'peran' => ['bendahara', 'kasir_koperasi'], 'url' => '/admin',
                'langkah' => [
                    ['target' => 'ringkasan-sapaan', 'judul' => 'Keuangan hari ini', 'isi' => 'Ringkasan penerimaan dan pekerjaan keuangan Anda.'],
                    ['target' => 'ringkasan-kerja', 'judul' => 'Antrean verifikasi', 'isi' => 'Bukti transfer menunggu, selisih kas, dan pengingat tutup buku tampil di sini.'],
                    ['target' => 'ringkasan-kpi', 'judul' => 'Tunggakan & penerimaan', 'isi' => 'Angka rupiah dirinci per unit. Ketuk untuk melihat umur piutang.'],
                    ['target' => 'ringkasan-akses', 'judul' => 'Tagihan & papan kendali', 'isi' => 'Pintasan ke tagihan, pembayaran, dan Papan Kendali integritas pembukuan.'],
                    ...$shell,
                ],
            ],
            'wali' => [
                'judul' => 'Tur Portal '.istilah('wali'), 'ringkas' => 'Kehadiran, hafalan, tagihan, dan bantuan.',
                'zona' => 'portal', 'peran' => ['wali_santri'], 'url' => '/portal',
                'langkah' => [
                    ['target' => 'portal-kepala', 'judul' => 'Assalamu‘alaikum', 'isi' => 'Nama dan kelas ananda tampil di sini. Bila punya lebih dari satu anak, pilih di bawah sapaan.'],
                    ['target' => 'portal-ringkas', 'judul' => 'Ringkasan ananda', 'isi' => 'Kehadiran, capaian hafalan, dan tagihan terbaru dalam satu layar.'],
                    ['target' => 'portal-navbawah', 'judul' => 'Menu bawah', 'isi' => 'Pindah ke Kehadiran, Hafalan, Tagihan, dan Pesan dengan satu ketukan.'],
                    ['target' => 'portal-bantuan', 'judul' => 'Butuh bantuan?', 'isi' => 'Tanya Pemandu AI, ulangi tur ini, atau kirim tiket bantuan ke pondok.'],
                ],
            ],
            'santri' => [
                'judul' => 'Tur Portal '.istilah('santri'), 'ringkas' => 'Jadwal, hafalan, nilai, dan AI Tutor.',
                'zona' => 'portal', 'peran' => ['santri'], 'url' => '/portal',
                'langkah' => [
                    ['target' => 'portal-kepala', 'judul' => 'Assalamu‘alaikum', 'isi' => 'Ini beranda portalmu: jadwal, hafalan, dan nilai.'],
                    ['target' => 'portal-ringkas', 'judul' => 'Hari ini', 'isi' => 'Ringkasan kehadiran dan target hafalan.'],
                    ['target' => 'portal-navbawah', 'judul' => 'Menu bawah', 'isi' => 'Buka Jadwal, Hafalan, Nilai, dan AI Tutor dari sini.'],
                    ['target' => 'portal-bantuan', 'judul' => 'Bantuan', 'isi' => 'Tanya Pemandu AI tentang cara memakai portal, atau ulangi tur ini kapan saja.'],
                ],
            ],
        ];
    }

    /** @return array<string, array<string, mixed>> skenario yang boleh untuk pengguna di zona tertentu */
    public static function untuk(User $user, ?string $zona = null): array
    {
        return array_filter(self::semua(), fn (array $sk): bool => ($zona === null || $sk['zona'] === $zona)
            && $user->hasAnyRole($sk['peran'])
            && (! isset($sk['izin']) || $user->can($sk['izin'])));
    }

    /** Skenario utama pengguna (untuk tawaran pertama kali), atau null. */
    public static function utama(User $user, string $zona): ?string
    {
        $kunci = array_key_first(self::untuk($user, $zona));

        return is_string($kunci) ? $kunci : null;
    }

    /** Tawaran "Mulai Tur Interaktif?" tampil bila skenario utama belum pernah selesai/dilewati. */
    public static function perluDitawarkan(User $user, string $zona): ?string
    {
        $kunci = self::utama($user, $zona);

        if ($kunci === null || session()->get("nq-tur-nanti.{$kunci}")) {
            return null;
        }

        $ada = TurProgres::query()->where('user_id', $user->id)->where('skenario', $kunci)->where('versi', '>=', self::VERSI)->exists();

        return $ada ? null : $kunci;
    }

    /**
     * JSON untuk `#nq-tur-data`: skenario terfilter + URL progres.
     *
     * @return array{skenario: array<string, mixed>, progres: string}
     */
    public static function data(User $user, string $zona): array
    {
        $skenario = [];

        foreach (self::untuk($user, $zona) as $kunci => $sk) {
            $skenario[$kunci] = ['judul' => $sk['judul'], 'versi' => self::VERSI, 'url' => url($sk['url']), 'langkah' => $sk['langkah']];
        }

        return ['skenario' => $skenario, 'progres' => route('tur.progres')];
    }

    public static function skrip(User $user, string $zona): string
    {
        $json = json_encode(self::data($user, $zona), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);

        return '<script type="application/json" id="nq-tur-data">'.$json.'</script>';
    }
}
