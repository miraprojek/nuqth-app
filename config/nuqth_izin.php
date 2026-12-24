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
        'api' => [
            'label' => 'REST API & Webhook',
            'aksi' => [
                'view' => 'Lihat token API & webhook',
                'kelola' => 'Buat/cabut token API & kelola webhook',
                'poll' => 'Ambil & laporkan notifikasi integrasi (n8n)',
            ],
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
        'silabus' => [
            'label' => 'Silabus & Bidang Studi',
            'aksi' => ['view' => 'Lihat silabus', 'kelola' => 'Kelola bidang studi, silabus & pemetaan'],
        ],
        'rencana_ajar' => [
            'label' => "RPP & I'dad Tadris",
            'aksi' => ['view' => 'Lihat', 'buat' => 'Susun & ajukan untuk mapel yang diampu', 'setujui' => 'Setujui atau kembalikan'],
        ],
        'capaian_kurikulum' => [
            'label' => 'Dasbor Capaian Kurikulum',
            'aksi' => ['view' => 'Lihat capaian silabus & pertemuan'],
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
        // Fase 4 — Akademik & Rapor. Pemegang `nilai.view` = staf kurikulum seunit (D-054).
        'komponen_nilai' => [
            'label' => 'Komponen Nilai & Pengaturan Rapor',
            'aksi' => ['view' => 'Lihat', 'kelola' => 'Atur komponen, bobot, predikat & template rapor'],
        ],
        'nilai' => [
            'label' => 'Nilai & Ketuntasan',
            'aksi' => [
                'view' => 'Lihat & kelola nilai semua kelas di unitnya',
                'input' => 'Input nilai mapel yang diampu',
                'finalkan' => 'Finalkan & kunci nilai mapel yang diampu',
                'buka_kunci' => 'Buka kunci nilai yang sudah final',
                'remedial' => 'Catat remedial',
                'sinkron_ujian' => 'Kirim nilai gabungan ujian (lisan, tulis, CBT) ke lembar nilai',
            ],
        ],
        'bank_soal' => [
            'label' => 'Bank Soal',
            'aksi' => ['view' => 'Lihat bank soal unit', 'kelola' => 'Tambah & ubah soal'],
        ],
        'ujian' => [
            'label' => 'Ujian, Kuis & CBT',
            'aksi' => [
                'view' => 'Lihat ujian & hasil',
                'kelola' => 'Buat & terbitkan ujian',
                'awasi' => 'Awasi sesi CBT (token, jeda, reset login)',
                'koreksi' => 'Koreksi esai & kirim nilai ujian',
            ],
        ],
        // Tahap 12C-1 — event ujian & kartu peserta (D-144). `cbt.hapus_sesi` terpisah dari `ujian.*` agar tidak ikut wildcard kurikulum.
        'ujian_event' => [
            'label' => 'Event Ujian & Kartu Peserta',
            'aksi' => [
                'view' => 'Lihat event ujian & pesertanya',
                'kelola' => 'Susun event, ruang, peserta & jenis ujian',
                'kartu' => 'Cetak & perbarui kartu peserta ber-QR',
                'kelayakan' => 'Tangguhkan / beri dispensasi peserta',
                'honor' => 'Lihat & atur estimasi honor dan draf RAB ujian',
            ],
        ],
        // Tahap 12C-2 — naskah soal ujian tulis & ujian lisan (D-151, D-153).
        'ujian_naskah' => [
            'label' => 'Naskah Soal Ujian Tulis',
            'aksi' => [
                'view' => 'Lihat status naskah semua jadwal',
                'susun' => 'Unggah naskah untuk mapel yang diampu',
                'telaah' => 'Telaah, minta revisi & setujui naskah',
                'gandakan' => 'Catat penggandaan & siapkan amplop',
            ],
        ],
        'ujian_lisan' => [
            'label' => 'Ujian Lisan (Syafahi)',
            'aksi' => ['view' => 'Lihat persiapan, antrean & rekap ujian lisan', 'kelola' => 'Susun template, pos, kelompok, rotasi & penguji'],
        ],
        'cbt' => [
            'label' => 'CBT (tindakan khusus)',
            'aksi' => ['hapus_sesi' => 'Hapus sesi CBT agar peserta mengulang dari awal'],
        ],
        'tugas' => [
            'label' => 'Tugas',
            'aksi' => ['view' => 'Lihat tugas', 'kelola' => 'Buat tugas, catat pengumpulan & beri nilai'],
        ],
        'rapor' => [
            'label' => 'Rapor & Legger',
            'aksi' => [
                'view' => 'Lihat rapor & legger',
                'wali_kelas' => 'Isi catatan & finalkan rapor kelas perwalian',
                'terbitkan' => 'Terbitkan rapor',
                'cetak' => 'Cetak rapor & legger PDF',
                'asts_terbitkan' => 'Terbitkan laporan ASTS ke portal',
            ],
        ],
        'skl' => [
            'label' => 'E-Ijazah / SKL Digital',
            'aksi' => ['view' => 'Lihat SKL', 'terbitkan' => 'Terbitkan SKL', 'cabut' => 'Cabut SKL'],
        ],
        // Tahap 12D-1 — QR verifikasi dokumen terpadu & analitik hasil belajar (D-164).
        'transkrip' => [
            'label' => 'Transkrip Nilai',
            'aksi' => ['view' => 'Lihat transkrip', 'kelola' => 'Isi nilai ujian sekolah', 'cetak' => 'Terbitkan & cetak transkrip'],
        ],
        'ijazah' => [
            'label' => 'Ijazah',
            'aksi' => [
                'view' => 'Lihat ijazah & pengajuan',
                'ajukan' => 'Ajukan ijazah untuk santri',
                'arsip' => 'Unggah & verifikasi arsip ijazah umum',
                'pengaturan' => 'Atur ornamen, nomor & syarat ijazah',
                'verifikasi_keuangan' => 'Verifikasi bebas tunggakan',
                'verifikasi_akademik' => 'Verifikasi kelulusan & rapor',
                'dispensasi' => 'Beri dispensasi syarat ijazah',
                'setujui' => 'Setujui & terbitkan ijazah',
            ],
        ],
        'verifikasi_dokumen' => [
            'label' => 'Verifikasi Dokumen (QR)',
            'aksi' => ['view' => 'Lihat daftar kode verifikasi dokumen', 'cabut' => 'Cabut kode verifikasi dokumen'],
        ],
        // Tahap 12E-1 — Analisis Potensi (D-188). `potensi.view` hanya membuka menu; data tetap butuh hasil_semua/hasil_kelas.
        'potensi' => [
            'label' => 'Analisis Potensi',
            'aksi' => [
                'view' => 'Buka menu Analisis Potensi',
                'kelola' => 'Ubah instrumen, butir, dan teks narasi',
                'sesi' => 'Kelola sesi, input kertas, impor, dan hitung ulang',
                'hasil_semua' => 'Lihat hasil semua santri di unitnya',
                'hasil_kelas' => 'Lihat hasil kelas perwalian',
                'hasil_kamar' => 'Lihat hasil santri kamar binaan',
                'grouping' => 'Bagi kelompok belajar',
                'cetak' => 'Cetak & ekspor laporan potensi',
                'persetujuan' => 'Catat & cabut persetujuan wali untuk asesmen',
            ],
        ],
        // Tahap 12E-2 — modul sendiri supaya `potensi.*` milik Admin Unit tidak ikut membuka IQ dan profil (D-196). Angka IQ juga diperiksa menurut peran.
        'potensi_bk' => [
            'label' => 'Asesmen BK: IQ & Profil Terpadu',
            'aksi' => [
                'iq_lihat' => 'Buka angka IQ & laporan psikolog (khusus BK, psikolog, pimpinan)',
                'iq_input' => 'Input & impor hasil IQ dari psikolog',
                'iq_verifikasi' => 'Verifikasi hasil IQ (khusus BK)',
                'profil_susun' => 'Susun profil potensi terpadu',
                'profil_setujui' => 'Setujui profil potensi terpadu (khusus BK)',
                'data_ekspor' => 'Ekspor seluruh data potensi satu santri',
                'data_hapus' => 'Hapus data potensi satu santri',
            ],
        ],
        'analitik' => [
            'label' => 'Analitik Hasil Belajar & Profil Perkembangan',
            'aksi' => ['view' => 'Lihat analitik hasil belajar & profil perkembangan', 'cetak' => 'Cetak laporan analitik & profil PDF'],
        ],
        // Fase 5 — Pembinaan. Cakupan tambahan: pembimbing halaqah, musyrif kamar, pembina ekskul (D-066).
        'tahfidz' => [
            'label' => 'Tahfidz, BTQ & Halaqah',
            'aksi' => [
                'view' => 'Lihat setoran, progres 30 juz & raport tahfidz',
                'setoran' => 'Catat setoran hafalan halaqah yang dibimbing',
                'tasmi' => "Uji tasmi' per juz",
                'target' => 'Atur target hafalan santri/kelas',
                'halaqah' => 'Kelola halaqah, anggota & setoran semua halaqah',
                'btq' => 'Kelola level BTQ & kenaikan level',
                'cetak' => 'Cetak raport tahfidz',
                'rekam' => 'Rekam, ganti & hapus bukti suara setoran santri binaan',
            ],
        ],
        // Tahap 12E-3 (D-202). Tanpa `semua`, cakupannya kelas perwalian dan kamar binaan.
        'kepribadian' => [
            'label' => 'Laporan Kepribadian',
            'aksi' => [
                'view' => 'Lihat laporan kepribadian santri binaan',
                'semua' => 'Cakupan semua santri di unitnya',
                'kelola' => 'Isi catatan pembina',
                'terbit' => 'Terbitkan & tarik laporan',
                'cetak' => 'Cetak & unduh PDF',
            ],
        ],
        'asrama' => [
            'label' => 'Asrama',
            'aksi' => [
                'view' => 'Lihat gedung, kamar, penghuni & presensi',
                'kelola' => 'Kelola gedung, kamar, musyrif & penempatan',
                'presensi' => 'Presensi malam/subuh kamar yang dibina',
                'kejadian' => 'Catat & tindak lanjuti kejadian asrama',
            ],
        ],
        'bk' => [
            'label' => 'BK & Kedisiplinan',
            'aksi' => [
                'view' => 'Lihat poin, rekap kasus & surat panggilan',
                'kategori' => 'Atur kategori poin & ambang tindakan',
                'catat' => 'Catat pelanggaran & prestasi',
                'batal' => 'Batalkan catatan poin',
                'surat' => 'Buat, terbitkan & tindak lanjuti surat panggilan',
                'kirim' => 'Kirim surat panggilan ke wali',
                'kasus' => 'Kelola kasus BK & rujukan',
                'karier' => 'Bimbingan karier & tes minat (RIASEC)',
            ],
        ],
        'konseling' => [
            'label' => 'Konseling (rahasia)',
            'aksi' => [
                'view' => 'Lihat jadwal & daftar sesi (tanpa isi catatan)',
                'catat' => 'Catat sesi & buka catatan rahasia (khusus konselor & mudir)',
            ],
        ],
        'uks' => [
            'label' => 'UKS / Poskestren',
            'aksi' => ['view' => 'Lihat kunjungan, pemeriksaan & imunisasi', 'catat' => 'Catat kunjungan, pemeriksaan & imunisasi'],
        ],
        'kesiswaan' => [
            'label' => 'Kesiswaan (7 Kebiasaan & Prestasi)',
            'aksi' => ['view' => 'Lihat rekap 7 kebiasaan, prestasi & talenta', 'kebiasaan' => 'Isi jurnal 7 Kebiasaan Anak Indonesia Hebat'],
        ],
        'ekskul' => [
            'label' => 'Ekstrakurikuler',
            'aksi' => ['view' => 'Lihat ekskul & anggota', 'kelola' => 'Kelola ekskul & anggota', 'presensi' => 'Presensi & nilai ekskul yang dibina'],
        ],
        'bsan' => [
            'label' => 'Pondok Aman & Nyaman',
            'aksi' => ['view' => 'Lihat laporan perundungan & hasil survei rasa aman', 'kelola' => 'Tindak lanjuti laporan & kelola survei'],
        ],
        // Fase 6 — Keuangan inti (SPEC §6.11, §9). Modul `jurnal` sudah dipakai Jurnal Mengajar (Fase 3),
        // maka jurnal akuntansi berada di bawah `keuangan` (D-072).
        'keuangan' => [
            'label' => 'Keuangan (Pembukuan & Laporan)',
            'aksi' => [
                'view' => 'Lihat papan kendali, jurnal, bagan akun & periode',
                'laporan' => 'Lihat & unduh laporan keuangan ISAK 35',
                'akun' => 'Kelola bagan akun, saldo awal & vendor',
                'jurnal' => 'Buat jurnal umum',
                'tutup_buku' => 'Ajukan tutup buku bulanan/tahunan',
                'tutup_buku_setujui' => 'Setujui tutup buku',
                'persetujuan' => 'Setujui/tolak transaksi besar',
            ],
        ],
        'tagihan' => [
            'label' => 'Tagihan & Piutang Santri',
            'aksi' => ['view' => 'Lihat tagihan & piutang', 'kelola' => 'Jenis tagihan, terbitkan tagihan, diskon/beasiswa & cicilan'],
        ],
        'pembayaran' => [
            'label' => 'Pembayaran Santri',
            'aksi' => ['view' => 'Lihat pembayaran & kwitansi', 'terima' => 'Terima pembayaran tunai/transfer', 'verifikasi' => 'Verifikasi bukti transfer'],
        ],
        'kas' => [
            'label' => 'Kas & Bank',
            'aksi' => ['view' => 'Lihat buku kas & bank', 'catat' => 'Catat kas masuk/keluar & mutasi bank', 'opname' => 'Opname kas & rekonsiliasi bank'],
        ],
        'pembatalan' => [
            'label' => 'Pembatalan Transaksi (Void)',
            'aksi' => ['ajukan' => 'Ajukan pembatalan transaksi terposting', 'setujui' => 'Setujui/tolak pembatalan (pemisahan tugas)'],
        ],
        // Fase 7 — Keuangan lanjutan (SPEC §6.10, §6.11, §9; D-082…).
        'gaji' => [
            'label' => 'Gaji & Honor',
            'aksi' => ['view' => 'Lihat penggajian & slip gaji', 'kelola' => 'Komponen gaji, tarif honor & hitung gaji', 'posting' => 'Posting & bayar gaji', 'pinjaman' => 'Kelola pinjaman pegawai'],
        ],
        'cuti' => [
            'label' => 'Cuti Pegawai',
            'aksi' => ['view' => 'Lihat pengajuan & saldo cuti', 'ajukan' => 'Ajukan cuti diri sendiri', 'setujui' => 'Setujui/tolak cuti', 'kelola' => 'Kelola jenis cuti & ajukan atas nama pegawai'],
        ],
        'utang' => [
            'label' => 'Utang Usaha',
            'aksi' => ['view' => 'Lihat utang vendor', 'kelola' => 'Catat utang', 'bayar' => 'Bayar utang'],
        ],
        'aset' => [
            'label' => 'Aset Tetap',
            'aksi' => ['view' => 'Lihat aset & penyusutan', 'kelola' => 'Catat aset & jalankan penyusutan'],
        ],
        'anggaran' => [
            'label' => 'Anggaran (RAPBS/RKAS)',
            'aksi' => ['view' => 'Lihat anggaran & realisasi, BKU', 'kelola' => 'Susun anggaran', 'sahkan' => 'Sahkan anggaran'],
        ],
        'bos' => [
            'label' => 'Dana BOS',
            'aksi' => ['view' => 'Lihat RKAS & realisasi BOS', 'kelola' => 'Catat realisasi BOS'],
        ],
        'pajak' => [
            'label' => 'Pusat Pajak',
            'aksi' => ['view' => 'Lihat bukti potong & setoran', 'kelola' => 'Catat setoran pajak'],
        ],
        'tabungan' => [
            'label' => 'Tabungan Santri',
            'aksi' => ['view' => 'Lihat tabungan & mutasi', 'kelola' => 'Buka rekening, setor & tarik'],
        ],
        'donasi' => [
            'label' => 'Donasi & Infak',
            'aksi' => ['view' => 'Lihat donasi & kampanye', 'kelola' => 'Catat donasi & kelola kampanye'],
        ],
        'koperasi' => [
            'label' => 'Koperasi & Laundry',
            'aksi' => ['view' => 'Lihat outlet, stok & laporan', 'kasir' => 'Transaksi di Kasir POS', 'kelola' => 'Kelola outlet, produk, stok & batas belanja',
                'topup_ajukan' => 'Ajukan top-up saldo santri', 'topup_verifikasi' => 'Verifikasi top-up saldo',
                'shift_verifikasi' => 'Verifikasi shift kasir & setoran', 'po' => 'Buat pesanan barang & terima barang', 'po_setujui' => 'Setujui pesanan barang',
                'opname' => 'Hitung stock opname', 'opname_sahkan' => 'Sahkan stock opname',
                'batas_wali' => 'Atur batas & PIN belanja anak (Portal Wali)', 'pin_reset' => 'Reset & buka kunci PIN belanja',
                'shu_susun' => 'Susun SHU koperasi tahunan', 'shu_sahkan' => 'Sahkan SHU koperasi'],
        ],
        'reward' => [
            'label' => 'Reward Asatidz & Pegawai',
            'aksi' => ['view' => 'Lihat reward & saldo pegawai', 'ajukan' => 'Ajukan reward', 'setujui' => 'Setujui reward'],
        ],
        // Fase 8 — Komunikasi & Layanan.
        'notifikasi' => [
            'label' => 'Notifikasi & Integrasi WhatsApp',
            'aksi' => ['view' => 'Lihat antrean & log notifikasi', 'kelola' => 'Atur jenis notifikasi, perangkat WA, mode uji'],
        ],
        'pengumuman' => [
            'label' => 'Pengumuman',
            'aksi' => ['view' => 'Lihat', 'create' => 'Buat & ubah draf', 'publish' => 'Terbitkan/kirim'],
        ],
        'pesan' => [
            'label' => 'Pesan & Chat',
            'aksi' => ['kirim' => 'Kirim pesan pribadi', 'grup' => 'Kelola grup kelas', 'moderasi' => 'Moderasi pesan & laporan'],
        ],
        'tiket' => [
            'label' => 'Pusat Bantuan',
            'aksi' => ['view' => 'Lihat semua tiket', 'ajukan' => 'Ajukan tiket', 'tangani' => 'Tangani & jawab tiket', 'kb' => 'Kelola artikel KB'],
        ],
        'surat' => [
            'label' => 'Persuratan',
            'aksi' => ['view' => 'Lihat', 'masuk' => 'Catat surat masuk', 'disposisi' => 'Disposisi', 'keluar' => 'Buat & terbitkan surat keluar', 'template' => 'Kelola templat'],
        ],
        // Tahap 12G-2: terpisah dari `surat.*` supaya pembuat surat tidak otomatis bisa mengesahkan.
        'surat_resmi' => [
            'label' => 'Surat Resmi (SK, SPA, Tugas, Keterangan)',
            'aksi' => [
                'view' => 'Lihat surat resmi',
                'kelola' => 'Buat, ajukan & ganti surat resmi',
                'profil' => 'Atur kop, logo, kode & nomor surat',
                'sahkan' => 'Sahkan atau kembalikan surat resmi',
                'cabut' => 'Cabut surat resmi',
            ],
        ],
        'rapat' => [
            'label' => 'Rapat',
            'aksi' => ['view' => 'Lihat', 'kelola' => 'Jadwalkan, undang, notulen'],
        ],
        'survei' => [
            'label' => 'Survei',
            'aksi' => ['view' => 'Lihat hasil', 'kelola' => 'Buat & buka/tutup', 'isi' => 'Mengisi survei'],
        ],
        'evoting' => [
            'label' => 'E-Voting',
            'aksi' => ['view' => 'Lihat', 'kelola' => 'Kelola pemilihan & hitung suara', 'pilih' => 'Memberikan suara'],
        ],
        'buku_tamu' => [
            'label' => 'Buku Tamu',
            'aksi' => ['view' => 'Lihat', 'catat' => 'Catat tamu'],
        ],
        'perpustakaan' => [
            'label' => 'Perpustakaan',
            'aksi' => ['view' => 'Lihat katalog', 'sirkulasi' => 'Pinjam/kembali & denda', 'kelola' => 'Kelola katalog & eksemplar'],
        ],
        'sarpras' => [
            'label' => 'Sarana & Prasarana',
            'aksi' => ['view' => 'Lihat', 'lapor' => 'Lapor kerusakan', 'pinjam' => 'Ajukan peminjaman', 'kelola' => 'Kelola inventaris, laporan, peminjaman & pemeliharaan'],
        ],
        'bel' => [
            'label' => 'Bel Digital',
            'aksi' => ['view' => 'Lihat', 'kelola' => 'Kelola profil, jadwal & suara', 'bunyikan' => 'Bunyikan bel manual'],
        ],
        'alumni' => [
            'label' => 'Alumni',
            'aksi' => ['view' => 'Lihat', 'kelola' => 'Kelola alumni & info', 'tracer' => 'Kirim tracer study', 'ekspor' => 'Ekspor data alumni', 'berkas' => 'Kelola berkas digital alumni', 'akun' => 'Aktifkan akun alumni'],
        ],
        // Fase 9 — Dasbor & mutu (SPEC §6.8, §6.9, §8).
        'kinerja' => [
            'label' => 'Kinerja Ustadz',
            'aksi' => [
                'view' => 'Lihat rapor kinerja & checklist semua ustadz',
                'mandiri' => 'Lihat kinerja sendiri, isi checklist & portofolio sendiri',
                'verifikasi' => 'Verifikasi checklist administrasi',
                'supervisi' => 'Kelola instrumen, jadwal & hasil supervisi',
                'pkg' => 'Penilaian kinerja (PKG/PKKS)',
                'tugas' => 'Kelola tugas tambahan',
            ],
        ],
        'mutu' => [
            'label' => 'Mutu & Manajemen Pondok',
            'aksi' => [
                'view' => 'Lihat Rapor Pondok, RKT, SOP, struktur & dokumen',
                'kelola' => 'Kelola RKT, SOP, SPMI & perbarui Rapor Pondok',
                'dokumen' => 'Kelola dokumen resmi',
                'akreditasi' => 'Kelola butir & bukti akreditasi',
                'evaluasi' => 'Evaluasi Mudir',
                'analitik' => 'Analitik akademik',
            ],
        ],
        // Tahap 12G-1: pengurus, tupoksi, dan konfirmasi SOP. Isi SOP tetap dikelola lewat mutu.kelola.
        'organisasi' => [
            'label' => 'Organisasi & Pengurus',
            'aksi' => [
                'view' => 'Lihat bagan & tupoksi, baca dan konfirmasi SOP',
                'kelola' => 'Kelola divisi, jabatan, tupoksi & masa khidmat',
                'tugaskan' => 'Tugaskan, ganti & cabut pengurus',
                'pantau' => 'Lihat rekap konfirmasi SOP',
            ],
        ],
        // Fase 10 — Portal, publik, SPMB & CMS (SPEC §6.2, §6.16, §11).
        'cms' => [
            'label' => 'Website Publik (Galeri, Berita)',
            'aksi' => [
                'view' => 'Lihat galeri, berita & permintaan hapus data',
                'kelola' => 'Kelola galeri pondok & berita (draf)',
                'terbit' => 'Terbitkan/tarik berita',
                'privasi' => 'Tangani permintaan hapus data',
            ],
        ],
        'spmb' => [
            'label' => 'SPMB / Penerimaan Santri Baru',
            'aksi' => [
                'view' => 'Lihat gelombang & pendaftar',
                'kelola' => 'Kelola gelombang, jalur & komponen tes',
                'verifikasi' => 'Verifikasi berkas & pendaftar',
                'seleksi' => 'Input nilai tes & hitung peringkat',
                'tetapkan' => 'Tetapkan kelulusan',
                'daftar_ulang' => 'Proses daftar ulang menjadi santri aktif',
            ],
        ],
        'portal' => [
            'label' => 'Portal Santri & Wali',
            'aksi' => [
                'akses' => 'Masuk portal santri/wali',
                'izin_ajukan' => 'Ajukan izin pulang anak (wali)',
                'transfer' => 'Konfirmasi transfer tagihan/tabungan/saldo (wali)',
                'profil' => 'Perbarui profil kontak sendiri',
                'ijazah_ajukan' => 'Ajukan ijazah & lihat statusnya',
                'tracer' => 'Isi tracer study sendiri (alumni)',
                'potensi' => 'Isi angket potensi & lihat hasil yang dibuka',
            ],
        ],
        'agent' => [
            'label' => 'AI Agent & MCP',
            'aksi' => [
                'view' => 'Lihat token, antrean persetujuan & log agent',
                'kelola' => 'Buat/perpanjang/cabut token agent & hentikan semua agent',
                'setujui' => 'Setujui/tolak aksi agent (R2)',
            ],
        ],
        'ai' => [
            'label' => 'Gerbang AI',
            'aksi' => ['pantau' => 'Lihat pemakaian & biaya AI', 'atur' => 'Atur penyedia, kuota & anggaran AI'],
        ],
        'ai_tutor' => [
            'label' => 'AI Tutor',
            'aksi' => ['pakai' => 'Belajar dengan AI Tutor (santri)', 'lihat_riwayat' => 'Baca riwayat AI Tutor santri binaan'],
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
                'absensi.*', 'izin_santri.*', 'jurnal.view', 'silabus.*', 'rencana_ajar.view', 'rencana_ajar.setujui', 'capaian_kurikulum.view', 'piket.*', 'keamanan_kelas.*', 'absensi_pegawai.*',
                'absensi_wajah.*', 'rfid.*', 'perangkat.*', 'kedatangan.*', 'persetujuan_data.*',
                'komponen_nilai.*', 'nilai.view', 'bank_soal.view', 'ujian.view', 'ujian_event.*', 'ujian_naskah.view', 'ujian_naskah.telaah', 'ujian_naskah.gandakan', 'ujian_lisan.*', 'cbt.hapus_sesi', 'tugas.view', 'rapor.view', 'rapor.terbitkan', 'rapor.asts_terbitkan', 'rapor.cetak', 'skl.*', 'verifikasi_dokumen.*', 'analitik.*',
                'transkrip.*', 'ijazah.view', 'ijazah.ajukan', 'ijazah.arsip', 'ijazah.pengaturan', 'ijazah.verifikasi_akademik',
                'tahfidz.*', 'asrama.*', 'bk.view', 'bk.kategori', 'uks.view', 'kesiswaan.*', 'ekskul.*',
                'tagihan.view', 'pembayaran.view',
                'cuti.view', 'cuti.ajukan', 'cuti.kelola',
                'notifikasi.*', 'pengumuman.*', 'pesan.*', 'tiket.*', 'surat.*', 'surat_resmi.view', 'surat_resmi.kelola', 'surat_resmi.profil', 'rapat.*', 'survei.*', 'evoting.*', 'buku_tamu.*',
                'perpustakaan.view', 'sarpras.*', 'bel.*', 'alumni.*',
                'kinerja.view', 'kinerja.tugas', 'mutu.view', 'mutu.kelola', 'mutu.dokumen', 'mutu.akreditasi', 'organisasi.*',
                'cms.*', 'spmb.*', 'agent.view', 'agent.setujui', 'ai.pantau', 'ai_tutor.lihat_riwayat', 'potensi.*', 'kepribadian.*', 'koperasi.pin_reset'],
        ],
        'mudir' => [
            'label' => 'Mudir / Pimpinan',
            'istilah' => 'mudir',
            'panel' => true,
            'istimewa' => true,
            'izin' => ['*.view', 'unit.akses_semua', 'rencana_ajar.setujui', 'absensi_wajah.mandiri', 'absensi_wajah.putuskan', 'bk.kirim',
                'keuangan.laporan', 'keuangan.persetujuan', 'keuangan.tutup_buku_setujui', 'pembatalan.setujui', 'anggaran.sahkan', 'cuti.setujui', 'koperasi.po_setujui', 'koperasi.opname_sahkan', 'koperasi.shu_sahkan', 'reward.setujui',
                'surat.disposisi', 'surat_resmi.sahkan', 'surat_resmi.cabut', 'rapat.kelola', 'pengumuman.publish', 'pesan.kirim', 'tiket.ajukan', 'sarpras.lapor', 'sarpras.pinjam', 'survei.isi', 'evoting.pilih', 'rapat.view',
                'kinerja.verifikasi', 'kinerja.supervisi', 'kinerja.pkg', 'mutu.kelola', 'mutu.akreditasi', 'mutu.evaluasi', 'mutu.analitik', 'organisasi.*', 'verifikasi_dokumen.cabut', 'analitik.cetak', 'ijazah.setujui', 'ijazah.dispensasi',
                'potensi.hasil_semua', 'potensi.cetak', 'potensi_bk.iq_lihat', 'kepribadian.semua', 'kepribadian.cetak', 'cms.terbit', 'spmb.tetapkan', 'agent.setujui', 'ai.pantau', 'ai_tutor.lihat_riwayat'],
        ],
        'wakil_kurikulum' => [
            'label' => 'Wakil Bidang Kurikulum',
            'panel' => true,
            'istimewa' => true,
            'izin' => ['organisasi.view', 'unit.view', 'tahun_ajaran.view', 'kalender.*', 'santri.view', 'pegawai.view', 'kelas.*', 'mapel.*', 'jadwal.*', 'ruang.view', 'kenaikan_kelas.run',
                'absensi.view', 'absensi.koreksi', 'jurnal.*', 'silabus.*', 'rencana_ajar.*', 'capaian_kurikulum.view', 'piket.*', 'keamanan_kelas.view', 'absensi_pegawai.view', 'absensi_wajah.mandiri',
                'komponen_nilai.*', 'nilai.*', 'bank_soal.*', 'ujian.*', 'ujian_event.*', 'ujian_naskah.*', 'ujian_lisan.*', 'tugas.*', 'rapor.view', 'rapor.terbitkan', 'rapor.asts_terbitkan', 'rapor.cetak', 'skl.view', 'skl.terbitkan', 'verifikasi_dokumen.view', 'analitik.*', 'transkrip.*', 'ijazah.view', 'ijazah.verifikasi_akademik',
                'tahfidz.view', 'tahfidz.target', 'tahfidz.btq', 'tahfidz.cetak', 'ekskul.view', 'cuti.ajukan', 'pengumuman.view', 'pengumuman.create', 'pesan.kirim', 'tiket.ajukan', 'sarpras.lapor', 'sarpras.pinjam', 'survei.isi', 'evoting.pilih', 'rapat.view',
                'kinerja.view', 'kinerja.mandiri', 'kinerja.verifikasi', 'kinerja.supervisi', 'mutu.view', 'mutu.analitik'],
        ],
        'wakil_kesiswaan' => [
            'label' => 'Wakil Bidang Kesiswaan',
            'panel' => true,
            'istimewa' => true,
            'izin' => ['organisasi.view', 'unit.view', 'tahun_ajaran.view', 'kalender.view', 'santri.view', 'santri.update', 'santri.cetak', 'wali.view', 'wali.update', 'kelas.view', 'mutasi.view',
                'absensi.view', 'absensi.koreksi', 'izin_santri.*', 'piket.view', 'keamanan_kelas.*',
                'absensi_wajah.mandiri', 'rfid.view', 'kedatangan.*', 'persetujuan_data.*',
                'tahfidz.view', 'asrama.*', 'bk.*', 'konseling.view', 'uks.view', 'kesiswaan.*', 'kepribadian.*', 'ekskul.*', 'bsan.*', 'cuti.ajukan',
                'pengumuman.view', 'pengumuman.create', 'pesan.moderasi', 'evoting.*', 'pesan.kirim', 'tiket.ajukan', 'sarpras.lapor', 'sarpras.pinjam', 'survei.isi', 'evoting.pilih', 'rapat.view'],
        ],
        'wakil_sarpras' => [
            'label' => 'Wakil Bidang Sarpras',
            'panel' => true,
            'istimewa' => true,
            'izin' => ['organisasi.view', 'unit.view', 'kalender.view', 'ruang.*', 'absensi_wajah.mandiri', 'cuti.ajukan', 'sarpras.*', 'bel.*', 'pesan.kirim', 'tiket.ajukan', 'sarpras.lapor', 'sarpras.pinjam', 'survei.isi', 'evoting.pilih', 'rapat.view'],
        ],
        'wakil_humas' => [
            'label' => 'Wakil Bidang Humas',
            'panel' => true,
            'istimewa' => true,
            'izin' => ['organisasi.view', 'unit.view', 'kalender.view', 'santri.view', 'wali.view', 'absensi_wajah.mandiri', 'cuti.ajukan',
                'pengumuman.*', 'pesan.*', 'survei.*', 'buku_tamu.*', 'alumni.view', 'alumni.kelola', 'alumni.tracer', 'surat.view', 'surat.masuk', 'surat.keluar', 'tiket.*', 'cms.*', 'spmb.view', 'spmb.verifikasi', 'pesan.kirim', 'tiket.ajukan', 'sarpras.lapor', 'sarpras.pinjam', 'survei.isi', 'evoting.pilih', 'rapat.view'],
        ],
        'ustadz' => [
            'label' => 'Ustadz',
            'istilah' => 'ustadz',
            'panel' => true,
            'istimewa' => false,
            'izin' => ['organisasi.view', 'kalender.view', 'santri.view_kelas', 'kelas.view', 'mapel.view', 'jadwal.view',
                'absensi.view', 'absensi.catat_sesi', 'jurnal.view', 'jurnal.isi', 'silabus.view', 'rencana_ajar.view', 'rencana_ajar.buat', 'capaian_kurikulum.view', 'piket.view', 'keamanan_kelas.lapor', 'absensi_wajah.mandiri',
                'nilai.input', 'nilai.finalkan', 'nilai.remedial', 'bank_soal.*', 'ujian.view', 'ujian.kelola', 'ujian.awasi', 'ujian.koreksi', 'ujian_naskah.susun', 'tugas.*',
                'tahfidz.view', 'tahfidz.setoran', 'tahfidz.tasmi', 'tahfidz.rekam', 'bk.catat', 'kesiswaan.kebiasaan', 'ekskul.view', 'ekskul.presensi', 'cuti.ajukan', 'pesan.kirim', 'tiket.ajukan', 'sarpras.lapor', 'sarpras.pinjam', 'survei.isi', 'evoting.pilih', 'rapat.view',
                'kinerja.mandiri'],
        ],
        'wali_kelas' => [
            'label' => 'Wali Kelas',
            'panel' => true,
            'istimewa' => false,
            'izin' => ['organisasi.view', 'kalender.view', 'santri.view_kelas', 'santri.cetak', 'kelas.view', 'mapel.view', 'jadwal.view',
                'absensi.view', 'absensi.catat_harian', 'absensi.catat_sesi', 'jurnal.view', 'jurnal.isi', 'silabus.view', 'rencana_ajar.view', 'rencana_ajar.buat', 'capaian_kurikulum.view',
                'izin_santri.view', 'izin_santri.create', 'piket.view', 'keamanan_kelas.lapor', 'absensi_wajah.mandiri',
                'nilai.input', 'nilai.finalkan', 'nilai.remedial', 'bank_soal.*', 'ujian.view', 'ujian.kelola', 'ujian.awasi', 'ujian.koreksi', 'ujian_naskah.susun', 'tugas.*',
                'rapor.view', 'rapor.wali_kelas', 'rapor.cetak', 'analitik.view', 'analitik.cetak',
                'tahfidz.view', 'tahfidz.setoran', 'tahfidz.tasmi', 'tahfidz.rekam', 'tahfidz.cetak', 'bk.view', 'bk.catat', 'kesiswaan.view', 'kesiswaan.kebiasaan', 'ekskul.view', 'ekskul.presensi', 'cuti.ajukan',
                'pesan.grup', 'pesan.kirim', 'tiket.ajukan', 'sarpras.lapor', 'sarpras.pinjam', 'survei.isi', 'evoting.pilih', 'rapat.view',
                'kinerja.mandiri', 'ai_tutor.lihat_riwayat', 'potensi.view', 'potensi.hasil_kelas', 'potensi.grouping', 'potensi.cetak', 'kepribadian.view', 'kepribadian.kelola', 'kepribadian.terbit', 'kepribadian.cetak'],
        ],
        'musyrif' => [
            'label' => 'Musyrif / Pembina Asrama',
            'panel' => true,
            'istimewa' => false,
            'izin' => ['organisasi.view', 'kalender.view', 'santri.view', 'wali.view',
                'absensi.view', 'izin_santri.view', 'izin_santri.create', 'izin_santri.gerbang',
                'absensi_wajah.mandiri', 'rfid.view', 'kedatangan.*', 'persetujuan_data.*',
                'tahfidz.view', 'tahfidz.rekam', 'asrama.view', 'asrama.presensi', 'asrama.kejadian', 'bk.catat', 'kesiswaan.kebiasaan', 'cuti.ajukan', 'pesan.kirim', 'tiket.ajukan', 'sarpras.lapor', 'sarpras.pinjam', 'survei.isi', 'evoting.pilih', 'rapat.view', 'ai_tutor.lihat_riwayat',
                'potensi.view', 'potensi.hasil_kamar', 'potensi.cetak', 'kepribadian.view', 'kepribadian.kelola', 'kepribadian.cetak'],
        ],
        'konselor' => [
            'label' => 'Konselor / BK',
            'panel' => true,
            'istimewa' => false,
            'izin' => ['organisasi.view', 'kalender.view', 'santri.view', 'wali.view', 'absensi.view', 'keamanan_kelas.view', 'keamanan_kelas.tindak_lanjut', 'absensi_wajah.mandiri',
                'asrama.view', 'bk.*', 'konseling.*', 'potensi.*', 'potensi_bk.*', 'kesiswaan.view', 'ekskul.view', 'bsan.*', 'cuti.ajukan', 'pesan.kirim', 'tiket.ajukan', 'sarpras.lapor', 'sarpras.pinjam', 'survei.isi', 'evoting.pilih', 'rapat.view'],
        ],
        // Psikolog dari biro luar (12E-2): hanya hasil potensi unit yang ditugaskan dan input IQ; tanpa data santri lain.
        'psikolog' => [
            'label' => 'Psikolog (eksternal)',
            'panel' => true,
            'istimewa' => true,
            'izin' => ['potensi.view', 'potensi.hasil_semua', 'potensi.cetak', 'potensi_bk.iq_lihat', 'potensi_bk.iq_input'],
        ],
        'petugas_uks' => [
            'label' => 'Petugas UKS',
            'panel' => true,
            'istimewa' => false,
            'izin' => ['organisasi.view', 'kalender.view', 'santri.view', 'izin_santri.view', 'izin_santri.create', 'absensi_wajah.mandiri', 'uks.*', 'asrama.view', 'cuti.ajukan', 'pesan.kirim', 'tiket.ajukan', 'sarpras.lapor', 'sarpras.pinjam', 'survei.isi', 'evoting.pilih', 'rapat.view'],
        ],
        'bendahara' => [
            'label' => 'Bendahara / Keuangan',
            'panel' => true,
            'istimewa' => true,
            'izin' => ['organisasi.view', 'unit.view', 'unit.akses_semua', 'tahun_ajaran.view', 'kalender.view', 'santri.view', 'wali.view', 'pegawai.view', 'pegawai.lihat_rekening', 'absensi_wajah.mandiri', 'ujian_event.view', 'ujian_event.honor', 'ijazah.view', 'ijazah.verifikasi_keuangan', 'ijazah.dispensasi',
                'keuangan.view', 'keuangan.laporan', 'keuangan.akun', 'keuangan.jurnal', 'keuangan.tutup_buku', 'tagihan.*', 'pembayaran.*', 'kas.*', 'pembatalan.ajukan',
                'gaji.*', 'cuti.view', 'cuti.ajukan', 'utang.*', 'aset.*', 'anggaran.view', 'anggaran.kelola', 'bos.*', 'pajak.*', 'tabungan.*', 'donasi.*',
                'koperasi.view', 'koperasi.kelola', 'koperasi.topup_verifikasi', 'koperasi.shift_verifikasi', 'koperasi.po', 'koperasi.po_setujui', 'koperasi.opname', 'koperasi.opname_sahkan', 'koperasi.pin_reset', 'koperasi.shu_susun', 'reward.view', 'reward.ajukan', 'agent.setujui', 'pesan.kirim', 'tiket.ajukan', 'sarpras.lapor', 'sarpras.pinjam', 'survei.isi', 'evoting.pilih', 'rapat.view'],
        ],
        'kasir_koperasi' => [
            'label' => 'Kasir Koperasi',
            'panel' => true,
            'istimewa' => false,
            'izin' => ['organisasi.view', 'absensi_wajah.mandiri', 'koperasi.view', 'koperasi.kasir', 'koperasi.po', 'koperasi.opname', 'cuti.ajukan', 'pesan.kirim', 'tiket.ajukan', 'sarpras.lapor', 'sarpras.pinjam', 'survei.isi', 'evoting.pilih', 'rapat.view'],
        ],
        'pustakawan' => [
            'label' => 'Pustakawan',
            'panel' => true,
            'istimewa' => false,
            'izin' => ['organisasi.view', 'kalender.view', 'absensi_wajah.mandiri', 'cuti.ajukan', 'perpustakaan.*', 'buku_tamu.view', 'pesan.kirim', 'tiket.ajukan', 'sarpras.lapor', 'sarpras.pinjam', 'survei.isi', 'evoting.pilih', 'rapat.view'],
        ],
        'tendik' => [
            'label' => 'Tendik / Staf',
            'panel' => true,
            'istimewa' => false,
            'izin' => ['organisasi.view', 'kalender.view', 'absensi_wajah.mandiri', 'cuti.ajukan', 'buku_tamu.*', 'surat.view', 'surat.masuk', 'pesan.kirim', 'tiket.ajukan', 'sarpras.lapor', 'sarpras.pinjam', 'survei.isi', 'evoting.pilih', 'rapat.view'],
        ],
        // Tahap 12G-1: penata struktur, tupoksi, SOP, dan persuratan tingkat pondok; pengesahan surat bukan haknya.
        'kesekretariatan' => [
            'label' => 'Kesekretariatan',
            'panel' => true,
            'istimewa' => true,
            'izin' => ['unit.view', 'unit.akses_semua', 'kalender.view', 'pegawai.view', 'mutu.view', 'mutu.kelola', 'organisasi.*', 'surat.*', 'surat_resmi.view', 'surat_resmi.kelola', 'surat_resmi.profil', 'buku_tamu.*',
                'absensi_wajah.mandiri', 'cuti.ajukan', 'pesan.kirim', 'tiket.ajukan', 'sarpras.lapor', 'sarpras.pinjam', 'survei.isi', 'evoting.pilih', 'rapat.view'],
        ],
        'santri' => [
            'label' => 'Santri',
            'istilah' => 'santri',
            'panel' => false,
            'istimewa' => false,
            'izin' => ['pesan.kirim', 'tiket.ajukan', 'survei.isi', 'evoting.pilih', 'perpustakaan.view', 'portal.akses', 'portal.profil', 'portal.ijazah_ajukan', 'portal.potensi', 'ai_tutor.pakai'],
        ],
        'wali_santri' => [
            'label' => 'Wali Santri',
            'istilah' => 'wali',
            'panel' => false,
            'istimewa' => false,
            'izin' => ['koperasi.topup_ajukan', 'koperasi.batas_wali', 'pesan.kirim', 'tiket.ajukan', 'survei.isi', 'evoting.pilih', 'portal.akses', 'portal.izin_ajukan', 'portal.transfer', 'portal.profil', 'portal.ijazah_ajukan', 'portal.potensi'],
        ],
        'alumni' => [
            'label' => 'Alumni',
            'panel' => false,
            'istimewa' => false,
            'izin' => ['pesan.kirim', 'tiket.ajukan', 'survei.isi', 'evoting.pilih', 'portal.akses', 'portal.profil', 'portal.ijazah_ajukan', 'portal.tracer'],
        ],
    ],

    /* Peran yang wajib memakai verifikasi dua langkah (SPEC §14). */
    'wajib_2fa' => ['super_admin', 'bendahara', 'mudir'],

    /* Batas jumlah akun aktif Super Admin (SPEC §5.1). */
    'maks_super_admin' => 2,

];
