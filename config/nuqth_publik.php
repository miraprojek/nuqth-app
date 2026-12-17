<?php

/*
|--------------------------------------------------------------------------
| Portal Publik — konten cadangan lokal (D-117)
|--------------------------------------------------------------------------
|
| Dipakai beranda publik bila Galeri Pondok belum berisi foto tayang untuk slot tertentu. Semua berkas ada di
| public/images/publik/demo/ (dibuat `php artisan publik:aset-demo`): <berkas>.webp (sumber) dan varian
| <berkas>-besar|detail|kartu|kartu2x|mini.webp. Tidak ada URL eksternal.
|
*/

return [

    'hero' => [
        ['slug' => 'contoh-tahfidz', 'berkas' => 'hero-1', 'kategori' => 'tahfidz', 'judul' => 'Halaqah Tahfidz Subuh',
            'judul_singkat' => 'Tahfidz', 'subjudul_singkat' => 'Menjaga hafalan bersama ustadz pembimbing'],
        ['slug' => 'contoh-asrama', 'berkas' => 'hero-2', 'kategori' => 'asrama', 'judul' => 'Asrama yang Menumbuhkan',
            'judul_singkat' => 'Asrama', 'subjudul_singkat' => 'Hidup tertib, mandiri, dan bersaudara'],
        ['slug' => 'contoh-adab-ilmu', 'berkas' => 'hero-3', 'kategori' => 'akademik', 'judul' => 'Adab Sebelum Ilmu',
            'judul_singkat' => 'Adab & Ilmu', 'subjudul_singkat' => 'Kurikulum pondok dan nasional yang seimbang'],
    ],

    'unggulan' => [
        ['slug' => 'contoh-tahfidz-30-juz', 'berkas' => 'kartu-1', 'kategori' => 'tahfidz', 'judul' => 'Program Tahfidz 30 Juz',
            'judul_singkat' => 'Tahfidz 30 Juz', 'subjudul_singkat' => 'Target bertahap & ujian tasmi\''],
        ['slug' => 'contoh-bahasa-arab', 'berkas' => 'kartu-2', 'kategori' => 'akademik', 'judul' => 'Lingkungan Berbahasa Arab',
            'judul_singkat' => 'Bahasa Arab', 'subjudul_singkat' => 'Muhadatsah harian & kitab'],
        ['slug' => 'contoh-asrama-putra', 'berkas' => 'kartu-3', 'kategori' => 'asrama', 'judul' => 'Asrama Putra',
            'judul_singkat' => 'Asrama Putra', 'subjudul_singkat' => 'Kamar bermusyrif, presensi malam'],
        ['slug' => 'contoh-asrama-putri', 'berkas' => 'kartu-4', 'kategori' => 'asrama', 'judul' => 'Asrama Putri',
            'judul_singkat' => 'Asrama Putri', 'subjudul_singkat' => 'Aman, nyaman, terpantau'],
        ['slug' => 'contoh-laboratorium', 'berkas' => 'kartu-5', 'kategori' => 'fasilitas', 'judul' => 'Laboratorium Sains & Komputer',
            'judul_singkat' => 'Laboratorium', 'subjudul_singkat' => 'Praktik sains & literasi digital'],
        ['slug' => 'contoh-perpustakaan', 'berkas' => 'kartu-6', 'kategori' => 'fasilitas', 'judul' => 'Perpustakaan Kitab & Umum',
            'judul_singkat' => 'Perpustakaan', 'subjudul_singkat' => 'Kitab turats hingga buku sains'],
        ['slug' => 'contoh-masjid', 'berkas' => 'kartu-7', 'kategori' => 'fasilitas', 'judul' => 'Masjid Pondok',
            'judul_singkat' => 'Masjid', 'subjudul_singkat' => 'Pusat ibadah & kajian'],
        ['slug' => 'contoh-ekstrakurikuler', 'berkas' => 'kartu-8', 'kategori' => 'kegiatan', 'judul' => 'Ekstrakurikuler & Kepanduan',
            'judul_singkat' => 'Ekstrakurikuler', 'subjudul_singkat' => 'Pramuka, panahan, jurnalistik'],
    ],

    /* Deskripsi & keunggulan untuk layar detail konten cadangan (≤ 6 butir, ikon dari IkonGaris). */
    'detail_bawaan' => [
        'deskripsi' => 'Contoh konten Portal Publik. Admin dapat menggantinya kapan saja dari menu Galeri Pondok tanpa mengubah kode: unggah foto, tulis judul singkat, pilih kategori dan slot tampil.',
        'keunggulan' => [
            ['ikon' => 'tahfidz', 'judul' => 'Pembimbing bersanad', 'teks' => 'Setoran harian tercatat dan terpantau wali.'],
            ['ikon' => 'kamar', 'judul' => 'Asrama terpantau', 'teks' => 'Musyrif mendampingi kegiatan harian santri.'],
            ['ikon' => 'nilai', 'judul' => 'Rapor terpadu', 'teks' => 'Akademik, diniyah, dan tahfidz dalam satu rapor.'],
            ['ikon' => 'kalender', 'judul' => 'Jadwal tertata', 'teks' => 'Kegiatan dari subuh hingga malam terjadwal.'],
            ['ikon' => 'santri', 'judul' => 'Pembinaan karakter', 'teks' => 'Tujuh kebiasaan baik dibiasakan setiap hari.'],
            ['ikon' => 'pesan', 'judul' => 'Komunikasi wali', 'teks' => 'Portal wali untuk kehadiran, nilai, dan tagihan.'],
        ],
    ],

    /* Domain email akun portal buatan sistem bila santri/wali tidak punya email (login juga bisa dengan HP/NIS). */
    'domain_akun' => env('NUQTH_DOMAIN_AKUN', 'akun.nuqth.local'),

    /* CAPTCHA formulir publik: soal (lokal, bawaan) atau turnstile (isi TURNSTILE_SITE_KEY & TURNSTILE_SECRET_KEY). */
    'captcha' => [
        'driver' => env('NUQTH_CAPTCHA', 'soal'),
        'turnstile_site' => env('TURNSTILE_SITE_KEY'),
        'turnstile_secret' => env('TURNSTILE_SECRET_KEY'),
    ],

    /* Lapisan awan (putih di atas hitam pekat, untuk mix-blend-mode: screen). */
    'awan' => ['awan-bawah-1.webp', 'awan-bawah-2.webp', 'awan-atas.webp'],

];
