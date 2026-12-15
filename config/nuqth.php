<?php

/*
|--------------------------------------------------------------------------
| Konfigurasi inti NUQTH APP
|--------------------------------------------------------------------------
|
| Nilai di sini adalah DEFAULT. Nilai yang berlaku dibaca dari tabel
| `settings` dan `feature_flags` (lihat App\Support\Settings dan
| App\Support\FeatureFlags). SPEC §6.15, §7.1.
|
*/

return [

    /*
    |--------------------------------------------------------------------------
    | Modul yang dapat dinyalakan/dimatikan (SPEC §6, tanda ⚙)
    |--------------------------------------------------------------------------
    |
    | key => [label, deskripsi, default]
    |
    */
    'modules' => [
        'spmb' => [
            'label' => 'SPMB / Penerimaan Santri Baru',
            'description' => 'Gelombang, jalur, formulir publik, seleksi, daftar ulang.',
            'default' => true,
        ],
        'anbk' => [
            'label' => 'ANBK / TKA',
            'description' => 'Arsip jadwal, sesi, hasil, rapor pendidikan (unit formal).',
            'default' => false,
        ],
        'p5' => [
            'label' => 'Kokurikuler / P5',
            'description' => 'Projek & asesmen kokurikuler (unit formal).',
            'default' => false,
        ],
        'rapor_smk' => [
            'label' => 'Rapor SMK',
            'description' => 'Template rapor khusus SMK.',
            'default' => false,
        ],
        'bos' => [
            'label' => 'Dana BOS',
            'description' => 'Anggaran & realisasi Dana BOS.',
            'default' => false,
        ],
        'koperasi' => [
            'label' => 'Koperasi & Laundry',
            'description' => 'Outlet barang/jasa, kasir, saldo santri, stok.',
            'default' => true,
        ],
        'pkg' => [
            'label' => 'Penilaian Kinerja (PKG/PKKS)',
            'description' => 'Penilaian kinerja guru & kepala sekolah.',
            'default' => false,
        ],
        'akreditasi' => [
            'label' => 'Akreditasi',
            'description' => 'Butir akreditasi & bukti.',
            'default' => false,
        ],
        'dapodik' => [
            'label' => 'Integrasi Dapodik/EMIS',
            'description' => 'Ekspor/sinkron data ke Dapodik/EMIS.',
            'default' => false,
        ],
        'pengabdian' => [
            'label' => 'Pengabdian / Magang Santri',
            'description' => 'Penempatan, absen lokasi, jurnal harian, nilai.',
            'default' => false,
        ],
        'dapur' => [
            'label' => 'Dapur & Katering',
            'description' => 'Menu harian, jumlah porsi, catatan alergi.',
            'default' => false,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Pengaturan bawaan (key => nilai default)
    |--------------------------------------------------------------------------
    |
    | Istilah (SPEC §2 prinsip 6) tidak boleh di-hardcode di UI: pakai
    | helper istilah('santri'), istilah('ustadz'), dst.
    |
    */
    'settings' => [
        'pondok.nama' => 'Pondok Pesantren',
        'pondok.tagline' => '',
        'pondok.alamat' => '',
        'pondok.telepon' => '',
        'pondok.email' => '',
        'pondok.kota_ttd' => '',
        'pondok.logo' => '',
        'pondok.status' => 'swasta',
        'pondok.kode_surat' => '',
        'pondok.sambutan_mudir' => '',
        'pondok.foto_hero' => '',
        'pondok.janji_santri' => '',
        'pondok.sponsor_kartu' => [],
        'pondok.rekening' => [],

        'istilah.santri' => 'Santri',
        'istilah.ustadz' => 'Ustadz',
        'istilah.mudir' => 'Mudir',
        'istilah.wali' => 'Wali Santri',
        'istilah.musyrif' => 'Musyrif', // pembina kamar asrama (Fase 5)

        // Kehadiran (Fase 3A, D-033). Hari sekolah ISO-8601 (1 = Senin … 7 = Ahad); bawaan Sabtu–Kamis, Jumat libur.
        'absensi.hari_sekolah' => [6, 7, 1, 2, 3, 4],
        'absensi.ambang_alpa_30_hari' => 3,
        'absensi.ambang_alpa_beruntun' => 2,
        'absensi.ambang_bolos_sesi' => 3,
        'absensi.toleransi_kembali_menit' => 15,

        // Wajah, lokasi, kiosk, RFID (Fase 3B, D-039…D-046). Geofence: daftar {nama, lat, lng, radius_m}.
        'absensi.geofence' => [],
        'absensi.wajah_ambang' => 0.5, // jarak Euclid descriptor face-api; makin kecil makin ketat
        'absensi.akurasi_gps_maks_m' => 100,
        'absensi.kecepatan_maks_kmh' => 200,
        'absensi.jam_batas_kedatangan' => '17:00', // batas datang pada hari terakhir libur
        'absensi.jeda_tempel_detik' => 60,
        'absensi.retensi_foto_bukti_hari' => 90,

        // Pembinaan (Fase 5, D-064…D-072).
        'tahfidz.nilai_lulus' => 70, // rata-rata kelancaran & tajwid minimal agar ziyadah dihitung hafal
        'tahfidz.toleransi_tertinggal' => 10, // persen di bawah laju target sebelum ditandai tertinggal
        'bk.jeda_panggilan_hari' => 3, // jadwal panggilan wali otomatis = hari ini + N hari kerja
        'bk.jam_panggilan' => '09:00',
        'bk.tempat_panggilan' => 'Ruang Bimbingan Konseling',

        // Keuangan (Fase 6, D-072…).
        'keuangan.ambang_transaksi_besar' => 5000000, // rupiah; ≥ ambang wajib persetujuan Mudir
        'keuangan.hari_verifikasi_bukti' => 2, // bukti transfer lebih lama dari N hari = peringatan
        'keuangan.batas_kas_tunai' => 10000000, // saldo kas tunai di atas ini = peringatan setor ke bank

        // Keuangan lanjutan (Fase 7, D-082…). Kredensial gateway TIDAK di sini, melainkan .env → config/services.php.
        'keuangan.gateway' => 'nonaktif', // nonaktif|midtrans|xendit
        'keuangan.gateway_kedaluwarsa_jam' => 24,
        'koperasi.batas_belanja_harian' => 50000, // rupiah per santri per hari; 0 = tanpa batas (bisa ditimpa per santri)
        'bos.batas_honor_persen_negeri' => 20, // batas belanja honor dari Dana BOS (persen pagu), dapat disesuaikan juknis terbaru
        'bos.batas_honor_persen_swasta' => 40,
    ],

    /*
    |--------------------------------------------------------------------------
    | Identitas minimal pondok (banner "identitas belum lengkap")
    |--------------------------------------------------------------------------
    |
    | kunci pengaturan atau yayasan.<kolom> => label yang ditampilkan.
    |
    */
    'identitas_wajib' => [
        'pondok.nama' => 'Nama pondok',
        'pondok.logo' => 'Logo',
        'pondok.alamat' => 'Alamat',
        'pondok.kota_ttd' => 'Kota tanda tangan',
        'pondok.telepon' => 'Telepon',
        'pondok.email' => 'Email',
        'yayasan.nama' => 'Nama yayasan',
    ],

    /*
    |--------------------------------------------------------------------------
    | Dokumen PDF (Fase 4, D-057)
    |--------------------------------------------------------------------------
    |
    | bentuk_arab: bentuk huruf & urutan visual Arab dikerjakan aplikasi (wajib untuk dompdf).
    | Set false bila memakai mesin PDF berbasis peramban (Browsershot) yang membentuk sendiri.
    |
    */
    'pdf' => [
        'bentuk_arab' => env('NUQTH_PDF_BENTUK_ARAB', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Cache
    |--------------------------------------------------------------------------
    */
    'cache_ttl' => 3600,

    /*
    |--------------------------------------------------------------------------
    | Data demo (hanya DemoSeeder, ditolak di production)
    |--------------------------------------------------------------------------
    */
    'demo' => [
        'admin_email' => env('DEMO_ADMIN_EMAIL', 'admin@nuqth.test'),
        'admin_password' => env('DEMO_ADMIN_PASSWORD', 'password'),
    ],

];
