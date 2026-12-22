<?php

namespace App\Support\Notifikasi;

/**
 * 20 jenis notifikasi bawaan (SPEC §10.3, D-096; + akun_portal Fase 10 D-118; + tugas_ujian Tahap 12C-2). Diisi ke tabel `notifikasi_jenis` oleh NotifikasiBawaanSeeder
 * (ProductionSeeder); admin dapat mengubah aktif/kanal/templat tanpa mengubah kode. Penanda {x} diisi data peristiwa,
 * {pondok} selalu tersedia. `contoh` dipakai Mode Uji / tombol "Kirim contoh".
 */
final class JenisBawaan
{
    /**
     * @var array<string, array{nama: string, deskripsi: string, penerima: string, kanal: list<string>, prioritas: string,
     *     aktif: bool, bundel_menit: int|null, templat: string, contoh: array<string, string>}>
     */
    public const DAFTAR = [
        'pengumuman' => [
            'nama' => 'Pengumuman', 'deskripsi' => 'Pengumuman baru yang tayang sesuai target.', 'penerima' => 'Sesuai target pengumuman',
            'kanal' => ['inapp', 'wa', 'push'], 'prioritas' => 'normal', 'aktif' => true, 'bundel_menit' => null,
            'templat' => "📢 {judul}\n\n{isi}\n\n— {pondok}",
            'contoh' => ['judul' => 'Libur akhir semester', 'isi' => 'Kegiatan belajar diliburkan mulai 22 Desember. Santri dijemput wali pukul 08.00–12.00.'],
        ],
        'tagihan_pengingat' => [
            'nama' => 'Pengingat tagihan', 'deskripsi' => 'H-3, hari jatuh tempo, dan H+7 bila belum lunas.', 'penerima' => 'Wali santri',
            'kanal' => ['wa', 'inapp'], 'prioritas' => 'normal', 'aktif' => true, 'bundel_menit' => null,
            'templat' => "Assalamu'alaikum Bapak/Ibu {nama_wali}. Pengingat tagihan {nama_tagihan} a.n. {nama_santri} sebesar {sisa}, jatuh tempo {jatuh_tempo} ({keterangan}). Abaikan pesan ini bila sudah membayar. — {pondok}",
            'contoh' => ['nama_wali' => 'Bapak Ahmad', 'nama_tagihan' => 'SPP Desember', 'nama_santri' => 'Muhammad Fatih', 'sisa' => 'Rp 750.000', 'jatuh_tempo' => '10/12/2026', 'keterangan' => 'H-3'],
        ],
        'pembayaran_diterima' => [
            'nama' => 'Pembayaran diterima', 'deskripsi' => 'Pembayaran tunai/transfer terverifikasi/gateway lunas.', 'penerima' => 'Wali santri',
            'kanal' => ['wa', 'inapp'], 'prioritas' => 'normal', 'aktif' => true, 'bundel_menit' => null,
            'templat' => 'Alhamdulillah, pembayaran {nama_santri} sebesar {jumlah} telah kami terima pada {tanggal} (kwitansi {nomor}). Jazakumullahu khairan. — {pondok}',
            'contoh' => ['nama_santri' => 'Muhammad Fatih', 'jumlah' => 'Rp 750.000', 'tanggal' => '05/12/2026', 'nomor' => 'KW-202612-0001'],
        ],
        'pembayaran_ditolak' => [
            'nama' => 'Bukti transfer ditolak', 'deskripsi' => 'Bukti transfer tidak dapat diverifikasi.', 'penerima' => 'Wali santri',
            'kanal' => ['wa', 'inapp'], 'prioritas' => 'normal', 'aktif' => true, 'bundel_menit' => null,
            'templat' => 'Mohon maaf, bukti transfer untuk {nama_santri} sebesar {jumlah} belum dapat kami verifikasi: {alasan}. Silakan unggah ulang bukti yang jelas. — {pondok}',
            'contoh' => ['nama_santri' => 'Muhammad Fatih', 'jumlah' => 'Rp 750.000', 'alasan' => 'nominal pada bukti tidak terbaca'],
        ],
        'psb_diterima' => [
            'nama' => 'Hasil seleksi PSB', 'deskripsi' => 'Calon santri dinyatakan diterima (modul SPMB, Fase 10).', 'penerima' => 'Calon wali santri',
            'kanal' => ['wa', 'email'], 'prioritas' => 'normal', 'aktif' => true, 'bundel_menit' => null,
            'templat' => 'Selamat! {nama_santri} dinyatakan DITERIMA di {pondok} jalur {jalur}. Informasi daftar ulang: {tautan}',
            'contoh' => ['nama_santri' => 'Aisyah Zahra', 'jalur' => 'Reguler', 'tautan' => 'https://contoh.sch.id/spmb'],
        ],
        'akun_portal' => [
            'nama' => 'Akun portal santri/wali', 'deskripsi' => 'Tautan atur sandi sekali pakai setelah daftar ulang SPMB (Fase 10).', 'penerima' => 'Wali santri',
            'kanal' => ['wa', 'email'], 'prioritas' => 'tinggi', 'aktif' => true, 'bundel_menit' => null,
            'templat' => "Assalamu'alaikum {nama}. Akun Portal {pondok} untuk {nama_santri} sudah dibuat. Atur sandi Anda (berlaku {kedaluwarsa}, sekali pakai): {tautan}",
            'contoh' => ['nama' => 'Bapak Hasan', 'nama_santri' => 'Aisyah Zahra', 'kedaluwarsa' => '23/12/2026', 'tautan' => 'https://contoh.sch.id/sandi/atur/…'],
        ],
        'jadwal_harian' => [
            'nama' => 'Jadwal harian', 'deskripsi' => 'Ringkasan jadwal pagi hari (volume besar; bawaan nonaktif).', 'penerima' => 'Santri/wali',
            'kanal' => ['push', 'inapp'], 'prioritas' => 'normal', 'aktif' => false, 'bundel_menit' => null,
            'templat' => "Jadwal {hari} untuk {nama_santri}:\n{jadwal}",
            'contoh' => ['hari' => 'Senin', 'nama_santri' => 'Muhammad Fatih', 'jadwal' => "07.00 Fiqih\n08.30 Bahasa Arab\n10.00 Matematika"],
        ],
        'absensi_sesi' => [
            'nama' => 'Ketidakhadiran per jam pelajaran', 'deskripsi' => 'Santri tidak hadir (alpa/bolos) pada satu sesi pelajaran.', 'penerima' => 'Wali santri',
            'kanal' => ['wa', 'inapp'], 'prioritas' => 'normal', 'aktif' => true, 'bundel_menit' => null,
            'templat' => '{nama_santri} tercatat {status} pada pelajaran {mapel}, {tanggal}. Bila ada keterangan, mohon hubungi wali kelas. — {pondok}',
            'contoh' => ['nama_santri' => 'Muhammad Fatih', 'status' => 'alpa', 'mapel' => 'Matematika', 'tanggal' => '05/12/2026'],
        ],
        'absensi_harian' => [
            'nama' => 'Ketidakhadiran harian', 'deskripsi' => 'Santri tidak hadir (alpa/sakit/izin) pada absen harian.', 'penerima' => 'Wali santri',
            'kanal' => ['wa', 'inapp'], 'prioritas' => 'normal', 'aktif' => true, 'bundel_menit' => null,
            'templat' => '{nama_santri} tercatat {status} pada {tanggal}. Bila ada keterangan, mohon hubungi wali kelas. — {pondok}',
            'contoh' => ['nama_santri' => 'Muhammad Fatih', 'status' => 'alpa', 'tanggal' => '05/12/2026'],
        ],
        'surat_panggilan_bk' => [
            'nama' => 'Surat panggilan BK', 'deskripsi' => 'Undangan wali hadir ke BK (ambang poin/kasus).', 'penerima' => 'Wali santri',
            'kanal' => ['wa', 'inapp'], 'prioritas' => 'normal', 'aktif' => true, 'bundel_menit' => null,
            'templat' => "Assalamu'alaikum Bapak/Ibu {nama_wali}. Kami mengundang Anda hadir pada {jadwal} di {tempat} untuk membicarakan pembinaan {nama_santri}. Surat no. {nomor}. — {pondok}",
            'contoh' => ['nama_wali' => 'Bapak Ahmad', 'jadwal' => 'Senin, 08/12/2026 09.00', 'tempat' => 'Ruang BK', 'nama_santri' => 'Muhammad Fatih', 'nomor' => '012/BK/XII/2026'],
        ],
        'uks_kunjungan' => [
            'nama' => 'Kunjungan UKS', 'deskripsi' => 'Santri berobat di UKS. Dirujuk ke RS/dijemput wali = prioritas tinggi (tembus jam tenang).', 'penerima' => 'Wali santri',
            'kanal' => ['wa', 'inapp'], 'prioritas' => 'normal', 'aktif' => true, 'bundel_menit' => null,
            'templat' => '{nama_santri} {kondisi} pada {waktu}. {keterangan} — Petugas UKS {pondok}',
            'contoh' => ['nama_santri' => 'Muhammad Fatih', 'kondisi' => 'dirujuk ke rumah sakit', 'waktu' => '05/12/2026 21.40', 'keterangan' => 'Mohon segera menghubungi petugas UKS.'],
        ],
        'nilai_baru' => [
            'nama' => 'Nilai baru (dibundel)', 'deskripsi' => 'Nilai yang difinalkan dikumpulkan maks. 2 jam lalu dikirim sekali.', 'penerima' => 'Wali santri',
            'kanal' => ['wa', 'inapp'], 'prioritas' => 'normal', 'aktif' => true, 'bundel_menit' => 120,
            'templat' => "Nilai baru {nama_santri} telah terbit:\n{baris}",
            'contoh' => ['nama_santri' => 'Muhammad Fatih', 'baris' => '• Matematika — UH 2: 86'],
        ],
        'laporan_kerusakan' => [
            'nama' => 'Laporan kerusakan sarpras', 'deskripsi' => 'Laporan baru dari scan QR ruang.', 'penerima' => 'Penanggung jawab sarpras',
            'kanal' => ['inapp', 'push', 'wa'], 'prioritas' => 'normal', 'aktif' => true, 'bundel_menit' => null,
            'templat' => 'Laporan kerusakan {nomor} di {ruang}: {judul} (prioritas {prioritas}). {tautan}',
            'contoh' => ['nomor' => 'LK-202612-0001', 'ruang' => 'Kelas 7A', 'judul' => 'Kipas angin mati', 'prioritas' => 'sedang', 'tautan' => ''],
        ],
        'tracer_alumni' => [
            'nama' => 'Tracer study alumni', 'deskripsi' => 'Tautan formulir tracer study bertoken.', 'penerima' => 'Alumni',
            'kanal' => ['wa', 'email'], 'prioritas' => 'normal', 'aktif' => true, 'bundel_menit' => null,
            'templat' => "Assalamu'alaikum {nama}. Mohon bantu kami mengisi tracer study alumni {pondok} (±3 menit): {tautan} — berlaku s.d. {kedaluwarsa}.",
            'contoh' => ['nama' => 'Abdullah Faqih', 'tautan' => 'https://contoh.sch.id/tracer/xxxx', 'kedaluwarsa' => '31/01/2027'],
        ],
        'izin_pulang' => [
            'nama' => 'Santri keluar/pulang', 'deskripsi' => 'Santri tercatat keluar gerbang dengan izin.', 'penerima' => 'Wali santri',
            'kanal' => ['wa', 'inapp'], 'prioritas' => 'normal', 'aktif' => true, 'bundel_menit' => null,
            'templat' => '{nama_santri} keluar pondok ({jenis_izin}) pada {waktu}, rencana kembali {rencana_kembali}. — {pondok}',
            'contoh' => ['nama_santri' => 'Muhammad Fatih', 'jenis_izin' => 'pulang', 'waktu' => '05/12/2026 13.00', 'rencana_kembali' => '07/12/2026 17.00'],
        ],
        'izin_kembali' => [
            'nama' => 'Santri kembali', 'deskripsi' => 'Santri tercatat kembali dari izin (beserta keterlambatan).', 'penerima' => 'Wali santri',
            'kanal' => ['wa', 'inapp'], 'prioritas' => 'normal', 'aktif' => true, 'bundel_menit' => null,
            'templat' => 'Alhamdulillah, {nama_santri} telah kembali ke pondok pada {waktu}{terlambat}. — {pondok}',
            'contoh' => ['nama_santri' => 'Muhammad Fatih', 'waktu' => '07/12/2026 16.45', 'terlambat' => ''],
        ],
        'kebiasaan_harian' => [
            'nama' => 'Ringkasan kebiasaan harian', 'deskripsi' => 'Ringkasan 7 kebiasaan harian santri (sore hari).', 'penerima' => 'Wali santri',
            'kanal' => ['inapp', 'wa'], 'prioritas' => 'normal', 'aktif' => true, 'bundel_menit' => null,
            'templat' => 'Ringkasan kebiasaan {nama_santri} hari ini ({tanggal}): {ringkasan}. — {pondok}',
            'contoh' => ['nama_santri' => 'Muhammad Fatih', 'tanggal' => '05/12/2026', 'ringkasan' => '6 dari 7 kebiasaan terlaksana'],
        ],
        'persetujuan_internal' => [
            'nama' => 'Persetujuan internal', 'deskripsi' => 'Pengajuan (transaksi besar, pembatalan, tutup buku, dll.) menunggu persetujuan.', 'penerima' => 'Pemegang izin persetujuan',
            'kanal' => ['inapp', 'push', 'email'], 'prioritas' => 'normal', 'aktif' => true, 'bundel_menit' => null,
            'templat' => 'Pengajuan {jenis} menunggu persetujuan Anda: {judul}. {tautan}',
            'contoh' => ['jenis' => 'transaksi besar', 'judul' => 'Pembelian proyektor Rp 6.500.000', 'tautan' => ''],
        ],
        'tugas_ujian' => [
            'nama' => 'Tugas ujian', 'deskripsi' => 'Penugasan pengawas, penguji, panitia, petugas, dan tenggat naskah ujian (Tahap 12C-2).', 'penerima' => 'Pegawai & santri senior yang ditugasi',
            'kanal' => ['inapp', 'push', 'wa'], 'prioritas' => 'normal', 'aktif' => true, 'bundel_menit' => null,
            'templat' => 'Tugas {event}: {rincian}. {tautan}',
            'contoh' => ['event' => 'PAS Ganjil 2026/2027', 'rincian' => 'Pengawas Ruang 2A, Senin 14/12 sesi 1', 'tautan' => ''],
        ],
        'agent_menunggu' => [
            'nama' => 'AI agent menunggu persetujuan', 'deskripsi' => 'Aksi AI agent R2 menunggu persetujuan manusia (Fase 12).', 'penerima' => 'Penanggung jawab agent',
            'kanal' => ['inapp', 'push'], 'prioritas' => 'normal', 'aktif' => true, 'bundel_menit' => null,
            'templat' => 'AI agent "{agent}" menunggu persetujuan untuk: {aksi}. {tautan}',
            'contoh' => ['agent' => 'Asisten Tata Usaha', 'aksi' => 'Kirim pengumuman rapat wali', 'tautan' => ''],
        ],
    ];

    /** @return list<string> */
    public static function kode(): array
    {
        return array_keys(self::DAFTAR);
    }
}
