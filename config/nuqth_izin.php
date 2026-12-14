<?php

/*
|--------------------------------------------------------------------------
| Registri izin & peran bawaan (SPEC §5, docs/DECISIONS.md D-016)
|--------------------------------------------------------------------------
|
| Izin berformat `modul.aksi`. Setiap fase MENAMBAH modulnya di sini;
| ProductionSeeder membuat izin/peran yang belum ada dan memberi izin bawaan
| hanya untuk izin/peran baru (kustomisasi pondok tidak tertimpa).
|
| Pola izin peran: '*' = semua, 'modul.*' = semua aksi modul, '*.view' = semua aksi view.
|
*/

return [

    'modul' => [
        'pengaturan' => [
            'label' => 'Pengaturan Pondok',
            'aksi' => ['view' => 'Lihat', 'update' => 'Ubah'],
        ],
        'modul' => [
            'label' => 'Modul Aktif',
            'aksi' => ['view' => 'Lihat', 'update' => 'Nyalakan/matikan'],
        ],
        'audit' => [
            'label' => 'Riwayat Aktivitas',
            'aksi' => ['view' => 'Lihat'],
        ],
        'unit' => [
            'label' => 'Unit Pendidikan',
            'aksi' => [
                'view' => 'Lihat',
                'create' => 'Tambah',
                'update' => 'Ubah',
                'delete' => 'Hapus',
                'akses_semua' => 'Akses data semua unit',
            ],
        ],
        'tahun_ajaran' => [
            'label' => 'Tahun Ajaran & Semester',
            'aksi' => [
                'view' => 'Lihat',
                'create' => 'Tambah',
                'update' => 'Ubah',
                'aktifkan' => 'Aktifkan, ganti semester, tutup',
            ],
        ],
        'kalender' => [
            'label' => 'Kalender Akademik',
            'aksi' => ['view' => 'Lihat', 'create' => 'Tambah', 'update' => 'Ubah', 'delete' => 'Hapus'],
        ],
        'akun' => [
            'label' => 'Pengguna & Akun',
            'aksi' => [
                'view' => 'Lihat',
                'create' => 'Tambah',
                'update' => 'Ubah data & unit',
                'status' => 'Aktifkan/nonaktifkan',
                'reset_sandi' => 'Reset kata sandi',
                'reset_2fa' => 'Reset verifikasi dua langkah',
                'login_as' => 'Masuk sebagai pengguna lain',
            ],
        ],
        'peran' => [
            'label' => 'Peran & Izin',
            'aksi' => [
                'view' => 'Lihat',
                'assign' => 'Berikan/cabut peran istimewa',
                'update' => 'Ubah izin peran & buat peran',
            ],
        ],
        'santri' => [
            'label' => 'Data Santri',
            'aksi' => [
                'view' => 'Lihat semua santri di unitnya',
                'view_kelas' => 'Lihat santri di kelas yang diampu/diwalikan',
                'create' => 'Tambah',
                'update' => 'Ubah',
                'delete' => 'Hapus',
                'lihat_nik' => 'Lihat NIK & catatan kesehatan lengkap',
                'cetak' => 'Cetak kartu santri & buku induk',
            ],
        ],
        'wali' => [
            'label' => 'Wali Santri',
            'aksi' => ['view' => 'Lihat', 'create' => 'Tambah', 'update' => 'Ubah & hubungkan ke santri'],
        ],
        'pegawai' => [
            'label' => 'Data Pegawai',
            'aksi' => [
                'view' => 'Lihat',
                'create' => 'Tambah',
                'update' => 'Ubah',
                'nonaktifkan' => 'Nonaktifkan',
                'lihat_rekening' => 'Lihat NIK & rekening lengkap',
            ],
        ],
        'kelas' => [
            'label' => 'Kelas / Rombel',
            'aksi' => [
                'view' => 'Lihat',
                'create' => 'Tambah',
                'update' => 'Ubah & atur pengampu',
                'delete' => 'Hapus',
                'anggota' => 'Tempatkan santri',
            ],
        ],
        'mapel' => [
            'label' => 'Mata Pelajaran',
            'aksi' => ['view' => 'Lihat', 'create' => 'Tambah', 'update' => 'Ubah', 'delete' => 'Hapus'],
        ],
        'jadwal' => [
            'label' => 'Jadwal & Jam Pelajaran',
            'aksi' => ['view' => 'Lihat', 'create' => 'Tambah', 'update' => 'Ubah', 'delete' => 'Hapus'],
        ],
        'ruang' => [
            'label' => 'Ruang',
            'aksi' => ['view' => 'Lihat', 'create' => 'Tambah', 'update' => 'Ubah', 'delete' => 'Hapus'],
        ],
        'impor' => [
            'label' => 'Pusat Impor Data',
            'aksi' => ['view' => 'Lihat riwayat impor', 'run' => 'Impor data'],
        ],
        'mutasi' => [
            'label' => 'Mutasi Santri',
            'aksi' => ['view' => 'Lihat', 'create' => 'Catat mutasi'],
        ],
        'kenaikan_kelas' => [
            'label' => 'Kenaikan Kelas',
            'aksi' => ['run' => 'Proses kenaikan kelas massal'],
        ],
        'absensi' => [
            'label' => 'Absensi Santri',
            'aksi' => [
                'view' => 'Lihat absensi, laporan kehadiran & rekap bolos',
                'catat_harian' => 'Absen harian kelas',
                'catat_sesi' => 'Absen per sesi/jam pelajaran',
                'koreksi' => 'Koreksi & susulan absensi hari yang sudah lewat',
            ],
        ],
        'izin_santri' => [
            'label' => 'Izin Keluar/Masuk Santri',
            'aksi' => [
                'view' => 'Lihat & cetak surat izin',
                'create' => 'Ajukan izin',
                'putuskan' => 'Setujui/tolak izin',
                'gerbang' => 'Catat santri keluar & kembali',
            ],
        ],
        'jurnal' => [
            'label' => 'Jurnal Mengajar',
            'aksi' => ['view' => 'Lihat', 'isi' => 'Isi jurnal sesi yang diajar', 'verifikasi' => 'Verifikasi jurnal'],
        ],
        'piket' => [
            'label' => 'Piket & Kelas Kosong',
            'aksi' => [
                'view' => 'Lihat jadwal piket & kelas kosong',
                'update' => 'Kelola jadwal piket',
                'pengganti' => 'Tugaskan ustadz pengganti',
            ],
        ],
        'keamanan_kelas' => [
            'label' => 'Keamanan Kelas',
            'aksi' => ['view' => 'Lihat laporan', 'lapor' => 'Laporkan santri tidak di kelas', 'tindak_lanjut' => 'Teruskan ke BK & tindak lanjut'],
        ],
        'absensi_pegawai' => [
            'label' => 'Absensi Pegawai',
            'aksi' => ['view' => 'Lihat & rekap', 'catat' => 'Catat absensi pegawai'],
        ],
        'absensi_wajah' => [
            'label' => 'Absensi Wajah & Lokasi',
            'aksi' => [
                'view' => 'Lihat riwayat absen wajah & lokasi',
                'mandiri' => 'Absen diri sendiri dengan wajah & lokasi',
                'daftar' => 'Daftarkan/hapus data wajah',
                'putuskan' => 'Setujui/tolak absen di luar geofence',
            ],
        ],
        'rfid' => [
            'label' => 'Kartu RFID',
            'aksi' => ['view' => 'Lihat kartu & riwayat tempel', 'kelola' => 'Daftarkan & blokir kartu'],
        ],
        'perangkat' => [
            'label' => 'Perangkat Absen (kiosk & pembaca)',
            'aksi' => ['view' => 'Lihat', 'kelola' => 'Tambah, putar token, nonaktifkan'],
        ],
        'kedatangan' => [
            'label' => 'Kedatangan Santri',
            'aksi' => ['view' => 'Lihat kedatangan setelah libur', 'catat' => 'Catat kedatangan'],
        ],
        'persetujuan_data' => [
            'label' => 'Persetujuan Data Wali (UU PDP)',
            'aksi' => ['view' => 'Lihat', 'catat' => 'Catat/cabut persetujuan GPS & wajah'],
        ],
    ],

    /*
    | slug => [
    |   label     : label bawaan (dapat ditimpa pengaturan `peran.<slug>`),
    |   istilah   : bila diisi, label bawaan = istilah(<kunci>) (SPEC §2 prinsip 6),
    |   panel     : boleh masuk panel admin (/admin),
    |   istimewa  : memberi/mencabut peran ini butuh izin `peran.assign`,
    |   izin      : izin bawaan,
    | ]
    */
    'peran' => [
        'super_admin' => [
            'label' => 'Super Admin',
            'panel' => true,
            'istimewa' => true,
            'izin' => ['*'],
        ],
        'admin_unit' => [
            'label' => 'Admin Unit / TU',
            'panel' => true,
            'istimewa' => true,
            'izin' => [
                'pengaturan.view', 'unit.view', 'tahun_ajaran.*', 'kalender.*',
                'akun.view', 'akun.create', 'akun.update', 'akun.status', 'akun.reset_sandi',
                'santri.*', 'wali.*', 'pegawai.view', 'pegawai.create', 'pegawai.update', 'kelas.*', 'mapel.*',
                'jadwal.*', 'ruang.*', 'impor.*', 'mutasi.*', 'kenaikan_kelas.*',
                'absensi.*', 'izin_santri.*', 'jurnal.view', 'piket.*', 'keamanan_kelas.*', 'absensi_pegawai.*',
                'absensi_wajah.*', 'rfid.*', 'perangkat.*', 'kedatangan.*', 'persetujuan_data.*',
            ],
        ],
        'mudir' => [
            'label' => 'Mudir / Pimpinan',
            'istilah' => 'mudir',
            'panel' => true,
            'istimewa' => true,
            'izin' => ['*.view', 'unit.akses_semua', 'absensi_wajah.mandiri', 'absensi_wajah.putuskan'],
        ],
        'wakil_kurikulum' => [
            'label' => 'Wakil Bidang Kurikulum',
            'panel' => true,
            'istimewa' => true,
            'izin' => ['unit.view', 'tahun_ajaran.view', 'kalender.*', 'santri.view', 'pegawai.view', 'kelas.*', 'mapel.*', 'jadwal.*', 'ruang.view', 'kenaikan_kelas.run',
                'absensi.view', 'absensi.koreksi', 'jurnal.*', 'piket.*', 'keamanan_kelas.view', 'absensi_pegawai.view', 'absensi_wajah.mandiri'],
        ],
        'wakil_kesiswaan' => [
            'label' => 'Wakil Bidang Kesiswaan',
            'panel' => true,
            'istimewa' => true,
            'izin' => ['unit.view', 'tahun_ajaran.view', 'kalender.view', 'santri.view', 'santri.update', 'santri.cetak', 'wali.view', 'wali.update', 'kelas.view', 'mutasi.view',
                'absensi.view', 'absensi.koreksi', 'izin_santri.*', 'piket.view', 'keamanan_kelas.*',
                'absensi_wajah.mandiri', 'rfid.view', 'kedatangan.*', 'persetujuan_data.*'],
        ],
        'wakil_sarpras' => [
            'label' => 'Wakil Bidang Sarpras',
            'panel' => true,
            'istimewa' => true,
            'izin' => ['unit.view', 'kalender.view', 'ruang.*', 'absensi_wajah.mandiri'],
        ],
        'wakil_humas' => [
            'label' => 'Wakil Bidang Humas',
            'panel' => true,
            'istimewa' => true,
            'izin' => ['unit.view', 'kalender.view', 'santri.view', 'wali.view', 'absensi_wajah.mandiri'],
        ],
        'ustadz' => [
            'label' => 'Ustadz',
            'istilah' => 'ustadz',
            'panel' => true,
            'istimewa' => false,
            'izin' => ['kalender.view', 'santri.view_kelas', 'kelas.view', 'mapel.view', 'jadwal.view',
                'absensi.view', 'absensi.catat_sesi', 'jurnal.view', 'jurnal.isi', 'piket.view', 'keamanan_kelas.lapor', 'absensi_wajah.mandiri'],
        ],
        'wali_kelas' => [
            'label' => 'Wali Kelas',
            'panel' => true,
            'istimewa' => false,
            'izin' => ['kalender.view', 'santri.view_kelas', 'santri.cetak', 'kelas.view', 'mapel.view', 'jadwal.view',
                'absensi.view', 'absensi.catat_harian', 'absensi.catat_sesi', 'jurnal.view', 'jurnal.isi',
                'izin_santri.view', 'izin_santri.create', 'piket.view', 'keamanan_kelas.lapor', 'absensi_wajah.mandiri'],
        ],
        'musyrif' => [
            'label' => 'Musyrif / Pembina Asrama',
            'panel' => true,
            'istimewa' => false,
            'izin' => ['kalender.view', 'santri.view', 'wali.view',
                'absensi.view', 'izin_santri.view', 'izin_santri.create', 'izin_santri.gerbang',
                'absensi_wajah.mandiri', 'rfid.view', 'kedatangan.*', 'persetujuan_data.*'],
        ],
        'konselor' => [
            'label' => 'Konselor / BK',
            'panel' => true,
            'istimewa' => false,
            'izin' => ['kalender.view', 'santri.view', 'wali.view', 'absensi.view', 'keamanan_kelas.view', 'keamanan_kelas.tindak_lanjut', 'absensi_wajah.mandiri'],
        ],
        'petugas_uks' => [
            'label' => 'Petugas UKS',
            'panel' => true,
            'istimewa' => false,
            'izin' => ['kalender.view', 'santri.view', 'izin_santri.view', 'izin_santri.create', 'absensi_wajah.mandiri'],
        ],
        'bendahara' => [
            'label' => 'Bendahara / Keuangan',
            'panel' => true,
            'istimewa' => true,
            'izin' => ['unit.view', 'unit.akses_semua', 'tahun_ajaran.view', 'kalender.view', 'santri.view', 'wali.view', 'pegawai.view', 'pegawai.lihat_rekening', 'absensi_wajah.mandiri'],
        ],
        'kasir_koperasi' => [
            'label' => 'Kasir Koperasi',
            'panel' => true,
            'istimewa' => false,
            'izin' => ['absensi_wajah.mandiri'],
        ],
        'pustakawan' => [
            'label' => 'Pustakawan',
            'panel' => true,
            'istimewa' => false,
            'izin' => ['kalender.view', 'absensi_wajah.mandiri'],
        ],
        'tendik' => [
            'label' => 'Tendik / Staf',
            'panel' => true,
            'istimewa' => false,
            'izin' => ['kalender.view', 'absensi_wajah.mandiri'],
        ],
        'santri' => [
            'label' => 'Santri',
            'istilah' => 'santri',
            'panel' => false,
            'istimewa' => false,
            'izin' => [],
        ],
        'wali_santri' => [
            'label' => 'Wali Santri',
            'istilah' => 'wali',
            'panel' => false,
            'istimewa' => false,
            'izin' => [],
        ],
        'alumni' => [
            'label' => 'Alumni',
            'panel' => false,
            'istimewa' => false,
            'izin' => [],
        ],
    ],

    /* Peran yang wajib memakai verifikasi dua langkah (SPEC §14). */
    'wajib_2fa' => ['super_admin', 'bendahara', 'mudir'],

    /* Batas jumlah akun aktif Super Admin (SPEC §5.1). */
    'maks_super_admin' => 2,

];
