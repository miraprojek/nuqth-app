<?php

/*
|--------------------------------------------------------------------------
| Skop token REST API v1 (& token agent MCP Fase 12) — SPEC §13.4, D-120
|--------------------------------------------------------------------------
|
| Setiap skop membuka sekumpulan izin `modul.aksi`. Izin efektif sebuah token =
| izin pemilik token ∩ izin yang dibuka skopnya. `unit.akses_semua` (pengubah cakupan data,
| bukan kemampuan) selalu ikut bila pemilik memilikinya.
|
| `sensitif` = setiap akses dicatat khusus di audit (`api.akses_sensitif`).
|
*/

return [
    'dashboard:read' => ['label' => 'Ringkasan pondok', 'grup' => 'Umum', 'izin' => [], 'sensitif' => false],
    'antrean:read' => ['label' => 'Yang perlu dikerjakan', 'grup' => 'Umum', 'izin' => [], 'sensitif' => false],
    'laporan:read' => ['label' => 'Laporan rekap', 'grup' => 'Umum', 'izin' => ['absensi.view', 'keuangan.laporan'], 'sensitif' => false],

    'santri:read' => ['label' => 'Baca santri & wali', 'grup' => 'Santri', 'izin' => ['santri.view', 'santri.view_kelas', 'wali.view', 'kelas.view'], 'sensitif' => false],
    'santri:write' => ['label' => 'Tambah & ubah santri', 'grup' => 'Santri', 'izin' => ['santri.create', 'santri.update', 'wali.create', 'wali.update'], 'sensitif' => false],
    'wali:read_contact' => ['label' => 'Kontak wali (HP & email)', 'grup' => 'Santri', 'izin' => ['wali.view'], 'sensitif' => true],

    'spmb:read' => ['label' => 'Baca SPMB', 'grup' => 'SPMB', 'izin' => ['spmb.view'], 'sensitif' => false],
    'spmb:write' => ['label' => 'Catat nilai tes SPMB', 'grup' => 'SPMB', 'izin' => ['spmb.seleksi'], 'sensitif' => false],

    'akademik:read' => ['label' => 'Baca akademik', 'grup' => 'Akademik', 'izin' => ['kelas.view', 'mapel.view', 'jadwal.view', 'nilai.view', 'absensi.view', 'jurnal.view'], 'sensitif' => false],
    'absensi:write' => ['label' => 'Catat absensi', 'grup' => 'Akademik', 'izin' => ['absensi.catat_harian', 'absensi.catat_sesi'], 'sensitif' => false],
    'jurnal_mengajar:write' => ['label' => 'Isi jurnal mengajar', 'grup' => 'Akademik', 'izin' => ['jurnal.isi'], 'sensitif' => false],
    'nilai:write' => ['label' => 'Input nilai', 'grup' => 'Akademik', 'izin' => ['nilai.input'], 'sensitif' => false],

    'tahfidz:read' => ['label' => 'Baca tahfidz', 'grup' => 'Pembinaan', 'izin' => ['tahfidz.view'], 'sensitif' => false],
    'tahfidz:write' => ['label' => 'Catat setoran hafalan', 'grup' => 'Pembinaan', 'izin' => ['tahfidz.setoran'], 'sensitif' => false],
    'asrama:read' => ['label' => 'Baca asrama & izin', 'grup' => 'Pembinaan', 'izin' => ['asrama.view', 'izin_santri.view'], 'sensitif' => false],
    'asrama:write' => ['label' => 'Ajukan izin santri', 'grup' => 'Pembinaan', 'izin' => ['izin_santri.create'], 'sensitif' => false],
    'bk:read' => ['label' => 'Baca kedisiplinan (BK)', 'grup' => 'Pembinaan', 'izin' => ['bk.view'], 'sensitif' => true],
    'uks:read' => ['label' => 'Baca kunjungan UKS', 'grup' => 'Pembinaan', 'izin' => ['uks.view'], 'sensitif' => true],

    'keuangan:read' => ['label' => 'Baca tagihan & pembayaran', 'grup' => 'Keuangan', 'izin' => ['keuangan.view', 'tagihan.view', 'pembayaran.view'], 'sensitif' => false],
    'tagihan:draft' => ['label' => 'Pratinjau tagihan massal (tanpa menyimpan)', 'grup' => 'Keuangan', 'izin' => ['tagihan.view', 'tagihan.kelola'], 'sensitif' => false],
    'pembayaran:verify_request' => ['label' => 'Ajukan bukti transfer untuk diverifikasi', 'grup' => 'Keuangan', 'izin' => ['pembayaran.view', 'pembayaran.terima'], 'sensitif' => false],

    'komunikasi:read' => ['label' => 'Baca pengumuman & tiket', 'grup' => 'Komunikasi', 'izin' => ['pengumuman.view', 'tiket.view'], 'sensitif' => false],
    'pengumuman:draft' => ['label' => 'Draf pengumuman', 'grup' => 'Komunikasi', 'izin' => ['pengumuman.create'], 'sensitif' => false],
    'pesan:send' => ['label' => 'Kirim pesan', 'grup' => 'Komunikasi', 'izin' => ['pesan.kirim'], 'sensitif' => false],
    'tiket:answer' => ['label' => 'Jawab tiket bantuan', 'grup' => 'Komunikasi', 'izin' => ['tiket.view', 'tiket.tangani'], 'sensitif' => false],
    'surat:read' => ['label' => 'Baca surat', 'grup' => 'Komunikasi', 'izin' => ['surat.view'], 'sensitif' => false],
    'surat:draft' => ['label' => 'Draf surat keluar', 'grup' => 'Komunikasi', 'izin' => ['surat.keluar'], 'sensitif' => false],

    'sarpras:read' => ['label' => 'Baca sarpras', 'grup' => 'Sarpras', 'izin' => ['sarpras.view'], 'sensitif' => false],
    'sarpras:write' => ['label' => 'Tangani laporan kerusakan', 'grup' => 'Sarpras', 'izin' => ['sarpras.kelola'], 'sensitif' => false],
    'kepegawaian:read' => ['label' => 'Baca pegawai', 'grup' => 'Kepegawaian', 'izin' => ['pegawai.view'], 'sensitif' => false],
    'cms:draft' => ['label' => 'Draf berita', 'grup' => 'Website', 'izin' => ['cms.kelola'], 'sensitif' => false],
    'sistem:read' => ['label' => 'Status sistem', 'grup' => 'Sistem', 'izin' => ['modul.view'], 'sensitif' => false],

    // Fase 12 (D-126): skop pengajuan R2 untuk AI agent. Selalu masuk Antrean Persetujuan Agent; manusia yang mengeksekusi.
    'santri:status' => ['label' => 'Ajukan ubah status santri (R2)', 'grup' => 'Santri', 'izin' => ['santri.view', 'santri.update'], 'sensitif' => false],
    'spmb:decide' => ['label' => 'Ajukan keputusan SPMB (R2)', 'grup' => 'SPMB', 'izin' => ['spmb.view', 'spmb.verifikasi', 'spmb.tetapkan'], 'sensitif' => false],
    'izin_santri:decide' => ['label' => 'Ajukan keputusan izin santri (R2)', 'grup' => 'Pembinaan', 'izin' => ['izin_santri.view', 'izin_santri.putuskan'], 'sensitif' => false],
    'tagihan:issue' => ['label' => 'Ajukan terbit tagihan massal (R2)', 'grup' => 'Keuangan', 'izin' => ['tagihan.view', 'tagihan.kelola'], 'sensitif' => false],
    'pembayaran:verify' => ['label' => 'Ajukan verifikasi bukti transfer (R2)', 'grup' => 'Keuangan', 'izin' => ['pembayaran.view', 'pembayaran.verifikasi'], 'sensitif' => false],
    'pengumuman:publish' => ['label' => 'Ajukan terbit pengumuman (R2)', 'grup' => 'Komunikasi', 'izin' => ['pengumuman.view', 'pengumuman.publish'], 'sensitif' => false],
    'agent:self' => ['label' => 'Pantau & batalkan aksi agent sendiri', 'grup' => 'Sistem', 'izin' => [], 'sensitif' => false],

    // Fase 13A (D-235): modul Tahap 12B–12G. Izin pembatas cakupan (kelas, kamar, unit) ikut dibuka supaya kelas Akses* membaca hak penanggung jawab dengan benar.
    'ujian:read' => ['label' => 'Baca ujian & pantau CBT', 'grup' => 'Akademik', 'izin' => ['ujian.view', 'ujian.awasi', 'ujian_event.view'], 'sensitif' => false],
    'kurikulum:read' => ['label' => 'Baca capaian kurikulum & analitik', 'grup' => 'Akademik', 'izin' => ['capaian_kurikulum.view', 'analitik.view', 'nilai.view', 'kelas.view', 'santri.view', 'santri.view_kelas'], 'sensitif' => false],
    'soal:draft' => ['label' => 'Ajukan soal ke bank soal (R2)', 'grup' => 'Akademik', 'izin' => ['bank_soal.view', 'bank_soal.kelola', 'nilai.view'], 'sensitif' => false],
    'rapor:draft' => ['label' => 'Buat PDF rapor kelas (tanpa menerbitkan)', 'grup' => 'Akademik', 'izin' => ['rapor.view', 'rapor.cetak', 'nilai.view', 'kelas.view'], 'sensitif' => false],
    'ijazah:read' => ['label' => 'Baca syarat ijazah', 'grup' => 'Akademik', 'izin' => ['ijazah.view', 'santri.view', 'santri.view_kelas'], 'sensitif' => false],
    'potensi:read' => ['label' => 'Baca Analisis Potensi (tanpa IQ)', 'grup' => 'Pembinaan', 'izin' => ['potensi.view', 'potensi.hasil_semua', 'potensi.hasil_kelas', 'potensi.hasil_kamar'], 'sensitif' => true],
    'potensi:draft' => ['label' => 'Draf sesi & narasi potensi', 'grup' => 'Pembinaan', 'izin' => ['potensi.view', 'potensi.sesi', 'potensi_bk.profil_susun', 'santri.view', 'santri.view_kelas'], 'sensitif' => true],
    'kepribadian:read' => ['label' => 'Baca kemajuan Laporan Kepribadian', 'grup' => 'Pembinaan', 'izin' => ['kepribadian.view', 'kepribadian.semua'], 'sensitif' => true],
    'bk:write' => ['label' => 'Catat pelanggaran & draf surat panggilan', 'grup' => 'Pembinaan', 'izin' => ['bk.view', 'bk.catat', 'bk.surat'], 'sensitif' => true],
    'asrama:record' => ['label' => 'Catat kejadian asrama', 'grup' => 'Pembinaan', 'izin' => ['asrama.view', 'asrama.kejadian'], 'sensitif' => false],
    'koperasi:read' => ['label' => 'Baca stok, penjualan & SHU koperasi', 'grup' => 'Keuangan', 'izin' => ['koperasi.view', 'keuangan.laporan'], 'sensitif' => false],
    'koperasi:draft' => ['label' => 'Draf pesanan barang koperasi', 'grup' => 'Keuangan', 'izin' => ['koperasi.view', 'koperasi.po'], 'sensitif' => false],
    'reward:request' => ['label' => 'Ajukan reward pegawai (R2)', 'grup' => 'Keuangan', 'izin' => ['reward.view', 'reward.ajukan'], 'sensitif' => false],
    'organisasi:read' => ['label' => 'Baca pengurus & konfirmasi SOP', 'grup' => 'Kepegawaian', 'izin' => ['organisasi.view', 'organisasi.pantau'], 'sensitif' => false],
    'surat_resmi:read' => ['label' => 'Baca daftar surat resmi', 'grup' => 'Komunikasi', 'izin' => ['surat_resmi.view'], 'sensitif' => false],
    'surat_resmi:draft' => ['label' => 'Draf surat resmi', 'grup' => 'Komunikasi', 'izin' => ['surat_resmi.view', 'surat_resmi.kelola'], 'sensitif' => false],
    'survei:read' => ['label' => 'Baca hasil survei', 'grup' => 'Komunikasi', 'izin' => ['survei.view'], 'sensitif' => false],
    'alumni:read' => ['label' => 'Baca ringkasan alumni', 'grup' => 'Komunikasi', 'izin' => ['alumni.view'], 'sensitif' => false],

    // Integrasi (bukan bagian §13.4; hanya REST API): polling notifikasi n8n.
    'notifikasi:poll' => ['label' => 'Ambil & laporkan notifikasi (n8n)', 'grup' => 'Integrasi', 'izin' => ['api.poll'], 'sensitif' => false],
];
