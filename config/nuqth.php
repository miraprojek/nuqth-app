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
        // Fase 8 (Komunikasi & Layanan).
        'perpustakaan' => [
            'label' => 'Perpustakaan',
            'description' => 'Katalog, eksemplar berbarcode, sirkulasi, denda otomatis, buku digital.',
            'default' => true,
        ],
        'evoting' => [
            'label' => 'E-Voting',
            'description' => 'Pemilihan ketua OSIS/organisasi: satu pemilih satu suara, rahasia.',
            'default' => true,
        ],
        'bel_digital' => [
            'label' => 'Bel Digital',
            'description' => 'Profil bel reguler/Ramadhan/ujian, jadwal per hari, layar bel/kiosk.',
            'default' => true,
        ],
        'alumni' => [
            'label' => 'Alumni & Tracer Study',
            'description' => 'Direktori alumni, info lowongan/beasiswa, tracer study bertoken.',
            'default' => true,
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
        'pondok.nama_arab' => '',
        'pondok.alamat' => '',
        'pondok.telepon' => '',
        'pondok.email' => '',
        'pondok.kota_ttd' => '',
        'pondok.logo' => '',
        'pondok.status' => 'swasta',
        'pondok.kode_surat' => '',
        'surat.koreksi_hijriah' => 1, // hari ditambahkan ke tanggal Hijriah tabular, hanya di surat resmi (D-225)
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
        'kurikulum.pekan_efektif' => 11, // per semester; target pertemuan = hishoh per pekan × angka ini bila silabus tidak menyebut target (D-143)

        // Pembinaan (Fase 5, D-064…D-072).
        'tahfidz.nilai_lulus' => 70, // rata-rata kelancaran & tajwid minimal agar ziyadah dihitung hafal
        'tahfidz.toleransi_tertinggal' => 10, // persen di bawah laju target sebelum ditandai tertinggal
        'tahfidz.audio_maks_mb' => 10, // ukuran rekaman setoran; batas PHP (upload_max_filesize) tetap berlaku bila lebih kecil
        'tahfidz.audio_maks_menit' => 5, // perekam berhenti sendiri pada durasi ini
        'bk.jeda_panggilan_hari' => 3, // jadwal panggilan wali otomatis = hari ini + N hari kerja
        'bk.jam_panggilan' => '09:00',
        'bk.tempat_panggilan' => 'Ruang Bimbingan Konseling',

        'potensi.iq_tampil_wali' => false, // angka IQ di profil untuk wali; bawaan mati, hasilnya dibahas lewat konsultasi BK (D-196)

        // Keuangan (Fase 6, D-072…).
        'keuangan.ambang_transaksi_besar' => 5000000, // rupiah; ≥ ambang wajib persetujuan Mudir
        'keuangan.hari_verifikasi_bukti' => 2, // bukti transfer lebih lama dari N hari = peringatan
        'keuangan.batas_kas_tunai' => 10000000, // saldo kas tunai di atas ini = peringatan setor ke bank

        // Keuangan lanjutan (Fase 7, D-082…). Kredensial gateway TIDAK di sini, melainkan .env → config/services.php.
        'keuangan.gateway' => 'nonaktif', // nonaktif|midtrans|xendit
        'keuangan.gateway_kedaluwarsa_jam' => 24,
        'koperasi.batas_belanja_harian' => 50000, // rupiah per santri per hari; 0 = tanpa batas (bisa ditimpa per santri)
        'koperasi.wajib_shift' => false, // penjualan hanya boleh saat shift kasir terbuka
        'koperasi.wajib_pin' => false, // bayar saldo ditolak bila santri belum punya PIN belanja
        'bos.batas_honor_persen_negeri' => 20, // batas belanja honor dari Dana BOS (persen pagu), dapat disesuaikan juknis terbaru
        'bos.batas_honor_persen_swasta' => 40,

        // Notifikasi (Fase 8, SPEC §10, D-093…). Jam tenang: pesan prioritas normal ditunda sampai jam selesai.
        'notifikasi.jam_tenang_mulai' => '21:00',
        'notifikasi.jam_tenang_selesai' => '05:00',
        'notifikasi.maks_percobaan' => 5,
        'notifikasi.wa_mode_uji' => false, // semua WA dialihkan ke nomor uji
        'notifikasi.wa_nomor_uji' => '',
        'notifikasi.wa_contoh_per_hari' => 3, // maks contoh per jenis per hari dalam mode uji

        // Komunikasi & layanan (Fase 8).
        'pesan.jam_kirim_mulai' => '05:00', // chat di luar jam ini ditolak (pemegang pesan.moderasi dikecualikan)
        'pesan.jam_kirim_selesai' => '21:00',
        'bantuan.ambang_yakin' => 0.35, // skor kecocokan KB minimal agar jawaban AI ditandai "yakin"
        'perpustakaan.denda_per_hari' => 500, // rupiah per eksemplar per hari terlambat
        'perpustakaan.lama_pinjam_hari' => 7,
        'perpustakaan.maks_pinjam' => 3,
        'salat.lintang' => -6.2, // koordinat pondok untuk jadwal salat di layar bel
        'salat.bujur' => 106.816,
        'salat.ihtiyat_menit' => 2,
        'tracer.masa_berlaku_hari' => 60,

        // Dasbor & mutu (Fase 9, D-104…). Tenggat input nilai semester berjalan (Y-m-d); kosong = tanpa tenggat.
        'nilai.tenggat_input' => '',
        'kinerja.hari_jurnal' => 7, // jendela "jurnal mengajar kosong" (hari ke belakang)

        // AI & agent (Fase 12, D-125…D-131). Kunci API TIDAK di sini (hanya .env → config/services.php).
        'ai.urutan_penyedia' => '', // mis. "groq,openai,gemini,anthropic" (utama + maks. 3 cadangan); kosong = AI_URUTAN di .env
        'ai.tutor_aktif' => true,
        'ai.pemandu_aktif' => true,
        'ai.esai_aktif' => false, // saran skor esai CBT; jawaban santri (tanpa nama) dikirim ke penyedia AI
        'ai.kuota_tutor_harian' => 20, // pertanyaan per santri per hari; 0 = tanpa batas
        'ai.kuota_pemandu_harian' => 30, // pertanyaan per pengguna per hari
        'ai.kuota_bantuan_harian' => 0, // jawaban AI Pusat Bantuan (per pelapor)
        'ai.kuota_esai_harian' => 200, // saran skor esai per guru per hari
        'ai.anggaran_bulanan' => 500000, // rupiah estimasi biaya penyedia per bulan; 0 = tanpa batas
        'ai.batas_per_menit' => 10, // pertanyaan per pengguna per menit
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
    | font_arab_dir: lokasi Traditional Arabic (Tahap 12D-1, D-165), lihat docs/FONT-PDF.md.
    |
    */
    'pdf' => [
        'bentuk_arab' => env('NUQTH_PDF_BENTUK_ARAB', true),
        // Folder berisi trado.ttf & tradbd.ttf (Traditional Arabic, tidak dibundel). Kosong → C:/Windows/Fonts, storage/app/fonts, lalu Amiri.
        'font_arab_dir' => env('NUQTH_FONT_ARAB_DIR'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Cache
    |--------------------------------------------------------------------------
    */
    'cache_ttl' => 3600,

    /*
    |--------------------------------------------------------------------------
    | REST API v1 & webhook keluar (Fase 11, D-120…D-123)
    |--------------------------------------------------------------------------
    */
    // Alamat proxy/load balancer di depan aplikasi, dipisah koma, atau `*` (D-240). Kosong = tidak ada proxy tepercaya.
    'proxy_tepercaya' => env('TRUSTED_PROXIES'),

    // Fase 12: AI agent MCP (D-125/D-126). Token stdio hanya dibaca di konsol (php artisan mcp:start nuqth).
    'agent' => [
        'batas_per_menit' => (int) env('NUQTH_AGENT_BATAS_PER_MENIT', 120),
        'token_stdio' => env('NUQTH_AGENT_TOKEN'),
    ],

    'api' => [
        'batas_per_menit' => (int) env('NUQTH_API_BATAS_PER_MENIT', 120),
        'token_maks_hari' => 90,
        'per_halaman_maks' => 100,
        'idempotensi_jam' => 24,
        'poll_sewa_menit' => 10,
        'poll_maks' => 100,
        'webhook_maks_percobaan' => 6,
        'webhook_batas_waktu_detik' => 10,
        // Production: tujuan webhook wajib https dan bukan alamat jaringan privat (anti-SSRF).
        'webhook_izinkan_lokal' => (bool) env('NUQTH_WEBHOOK_IZINKAN_LOKAL', false),
    ],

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
