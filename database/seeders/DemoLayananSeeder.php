<?php

namespace Database\Seeders;

use App\Actions\Komunikasi\Alumni\SimpanAlumni;
use App\Actions\Komunikasi\Alumni\SimpanInfoAlumni;
use App\Actions\Komunikasi\Bantuan\AjukanTiket;
use App\Actions\Komunikasi\Bantuan\SimpanArtikelKb;
use App\Actions\Komunikasi\BukuTamu\CatatTamu;
use App\Actions\Komunikasi\Pengumuman\SimpanPengumuman;
use App\Actions\Komunikasi\Pengumuman\TerbitkanPengumuman;
use App\Actions\Komunikasi\Perpustakaan\KembalikanBuku;
use App\Actions\Komunikasi\Perpustakaan\PinjamBuku;
use App\Actions\Komunikasi\Perpustakaan\SimpanBuku;
use App\Actions\Komunikasi\Perpustakaan\TambahEksemplar;
use App\Actions\Sarpras\Bel\AktifkanProfilBel;
use App\Actions\Sarpras\Bel\SimpanJadwalBel;
use App\Actions\Sarpras\Bel\SimpanProfilBel;
use App\Actions\Sarpras\Bel\SimpanSuaraBel;
use App\Actions\Sarpras\LaporKerusakan;
use App\Actions\Sarpras\SimpanInventaris;
use App\Actions\Sarpras\SimpanJadwalPemeliharaan;
use App\Actions\Sistem\SimpanPerangkatWa;
use App\Actions\Surat\BuatSuratKeluar;
use App\Actions\Surat\CatatSuratMasuk;
use App\Actions\Surat\SimpanTemplatSurat;
use App\Actions\Surat\TerbitkanSuratKeluar;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Enums\StatusSantri;
use App\Models\PerpustakaanEksemplar;
use App\Models\Ruang;
use App\Models\Santri;
use App\Models\Unit;
use App\Models\User;
use App\Models\WaDevice;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Data demo Fase 8 — Komunikasi & Layanan (unit TMI): perangkat WA driver log (tidak mengirim apa pun), 50 judul buku
 * (kitab & umum) beserta eksemplar & beberapa peminjaman (satu terlambat berdenda), 15 artikel basis pengetahuan,
 * 10 tiket dari berbagai peran, surat masuk/keluar & templat, 5 laporan kerusakan (biasa, rahasia, anonim via QR),
 * inventaris & jadwal pemeliharaan, profil bel reguler (aktif) + Ramadhan, alumni & info alumni, pengumuman, tamu.
 * Semua lewat ActionRunner; idempoten (dilewati bila perangkat WA demo sudah ada).
 */
class DemoLayananSeeder extends Seeder
{
    private const WA_DEMO = 'WA Broadcast (demo, driver log)';

    private const KITAB = [
        ['Fathul Qarib', 'Ibnu Qasim al-Ghazi'], ['Safinatun Najah', 'Salim bin Sumair'], ["Ta'limul Muta'allim", 'Az-Zarnuji'],
        ['Al-Jurumiyah', 'Ibnu Ajurrum'], ['Nadzam Imrithi', 'Syarafuddin al-Imrithi'], ['Alfiyah Ibnu Malik', 'Ibnu Malik'],
        ['Bulughul Maram', 'Ibnu Hajar al-Asqalani'], ['Riyadhus Shalihin', 'Imam an-Nawawi'], ["Al-Arba'in an-Nawawiyah", 'Imam an-Nawawi'],
        ['Tafsir Jalalain', 'Jalaluddin al-Mahalli & as-Suyuthi'], ["Aqidatul 'Awam", 'Ahmad al-Marzuqi'], ['Akhlaq lil Banin', 'Umar bin Ahmad Baraja'],
        ['Mabadi Fiqhiyyah', 'Umar Abdul Jabbar'], ['Hidayatus Sibyan', "Sa'id bin Sa'd Nabhan"], ['Tuhfatul Athfal', 'Sulaiman al-Jamzuri'],
        ['An-Nahwu al-Wadhih', 'Ali al-Jarim & Musthafa Amin'], ['Al-Amtsilah at-Tashrifiyyah', "Ma'shum bin Ali"], ['Durusul Lughah al-Arabiyah', 'V. Abdur Rahim'],
        ['Khulashah Nurul Yaqin', 'Umar Abdul Jabbar'], ['Washaya al-Aba lil Abna', 'Muhammad Syakir'], ['Sullamut Taufiq', 'Abdullah bin Husain Ba\'alawi'],
        ['Matan al-Ghayah wat Taqrib', 'Abu Syuja\''], ['Al-Adzkar', 'Imam an-Nawawi'], ['Minhajul Abidin', 'Imam al-Ghazali'], ['Bidayatul Hidayah', 'Imam al-Ghazali'],
    ];

    private const UMUM = [
        'Matematika', 'Bahasa Indonesia', 'Bahasa Inggris', 'Ilmu Pengetahuan Alam', 'Ilmu Pengetahuan Sosial',
        'Pendidikan Pancasila', 'Informatika', 'Seni Budaya', 'Sejarah Kebudayaan Islam', 'Prakarya',
    ];

    private ActionRunner $runner;

    private Actor $admin;

    public function run(ActionRunner $runner): void
    {
        $unit = Unit::query()->where('kode', 'TMI')->first();
        $admin = User::query()->where('email', (string) config('nuqth.demo.admin_email'))->first();

        if ($unit === null || $admin === null || WaDevice::query()->where('nama', self::WA_DEMO)->exists()) {
            return;
        }

        $this->runner = $runner;
        $this->admin = Actor::fromUser($admin);

        $this->jalankan(SimpanPerangkatWa::class, ['nama' => self::WA_DEMO, 'peran' => 'broadcast', 'driver' => 'log', 'urutan' => 1, 'batas_per_menit' => 20, 'aktif' => true]);
        $this->jalankan(SimpanPerangkatWa::class, ['nama' => 'WA OTP (demo, driver log)', 'peran' => 'otp', 'driver' => 'log', 'urutan' => 1, 'batas_per_menit' => 30, 'aktif' => true]);

        $this->perpustakaan($unit);
        $this->bantuan();
        $this->surat($unit);
        $this->sarpras($unit, $admin);
        $this->bel($unit);
        $this->alumni();
        $this->lainLain();
    }

    private function perpustakaan(Unit $unit): void
    {
        $judul = array_map(fn (array $k): array => ['judul' => $k[0], 'pengarang' => $k[1], 'bahasa' => 'ar'], self::KITAB);

        // 25 kitab + 25 buku pelajaran umum (kelas VII–IX) = 50 judul.
        foreach (['VII', 'VIII', 'IX'] as $j => $kelas) {
            foreach (self::UMUM as $mapel) {
                $judul[] = ['judul' => "{$mapel} Kelas {$kelas}", 'pengarang' => 'Tim Penyusun', 'bahasa' => 'id', 'tahun_terbit' => 2023 + $j];
            }
        }

        foreach (array_slice($judul, 0, 50) as $i => $b) {
            $id = (int) $this->jalankan(SimpanBuku::class, [...$b, 'unit_id' => $unit->id])->data['id'];
            $this->jalankan(TambahEksemplar::class, ['perpustakaan_buku_id' => $id, 'jumlah' => 1 + ($i % 3)]);
        }

        $santri = Santri::query()->withoutGlobalScopes()->where('unit_id', $unit->id)->where('status', StatusSantri::Aktif->value)->orderBy('id')->limit(6)->pluck('id');
        $barcode = PerpustakaanEksemplar::query()->orderBy('id')->limit(6)->pluck('barcode');

        foreach ($santri as $i => $santriId) {
            if (! isset($barcode[$i])) {
                break;
            }

            $tanggal = today()->subDays([3, 5, 9, 12, 20, 2][$i]);
            $this->jalankan(PinjamBuku::class, ['barcode' => $barcode[$i], 'santri_id' => $santriId, 'tanggal' => $tanggal->toDateString()]);
        }

        // Satu dikembalikan terlambat (berdenda, belum dibayar) dan satu tepat waktu.
        if (isset($barcode[4], $barcode[5])) {
            $this->jalankan(KembalikanBuku::class, ['barcode' => $barcode[4], 'kondisi' => 'baik', 'tanggal' => today()->toDateString()]);
            $this->jalankan(KembalikanBuku::class, ['barcode' => $barcode[5], 'kondisi' => 'baik', 'tanggal' => today()->toDateString()]);
        }
    }

    private function bantuan(): void
    {
        $artikel = [
            ['akun', 'Lupa kata sandi', 'Pada halaman masuk, pilih "Lupa kata sandi", lalu ikuti tautan yang dikirim ke email atau WhatsApp terdaftar.'],
            ['akun', 'Mengaktifkan verifikasi dua langkah', 'Buka Profil → Keamanan, pindai kode QR dengan aplikasi autentikator, lalu simpan kode pemulihan di tempat aman.'],
            ['akun', 'Mengganti nomor WhatsApp', 'Nomor WhatsApp wali diubah oleh admin unit setelah verifikasi identitas. Ajukan tiket kategori Akun.'],
            ['keuangan', 'Cara membayar tagihan', 'Bayar lewat virtual account yang tertera di tagihan, atau transfer lalu unggah bukti di menu Tagihan.'],
            ['keuangan', 'Bukti transfer ditolak', 'Pastikan foto jelas, nominal dan tanggal terbaca, serta rekening tujuan sesuai. Unggah ulang bukti yang benar.'],
            ['keuangan', 'Kelebihan bayar menjadi titipan', 'Kelebihan bayar disimpan sebagai titipan dan otomatis dipakai untuk tagihan berikutnya.'],
            ['keuangan', 'Kwitansi pembayaran', 'Kwitansi digital terbit otomatis setelah pembayaran diverifikasi; unduh dari menu Riwayat Pembayaran.'],
            ['akademik', 'Melihat nilai dan rapor', 'Nilai tampil setelah difinalkan guru. Rapor dapat diunduh setelah dirilis wali kelas.'],
            ['akademik', 'Jadwal ujian', 'Jadwal ujian tampil di menu Ujian. Kartu peserta dicetak oleh panitia.'],
            ['kesantrian', 'Mengajukan izin pulang', 'Izin pulang diajukan wali melalui musyrif atau aplikasi, dan berlaku setelah disetujui.'],
            ['kesantrian', 'Jadwal kunjungan wali', 'Kunjungan wali mengikuti jadwal kalender pondok. Lapor di pos dan isi buku tamu.'],
            ['kesantrian', 'Santri sakit di asrama', 'Petugas UKS akan menghubungi wali bila santri dirujuk atau perlu dijemput.'],
            ['aplikasi', 'Notifikasi WhatsApp tidak masuk', 'Pastikan nomor benar. Pesan non-darurat ditahan pukul 21.00–05.00 dan dikirim pagi hari.'],
            ['aplikasi', 'Memasang aplikasi di ponsel', 'Buka situs di peramban ponsel, pilih "Tambahkan ke layar utama" agar terpasang seperti aplikasi.'],
            ['lainnya', 'Melapor kerusakan fasilitas', 'Pindai kode QR di pintu ruangan, isi uraian dan foto. Laporan bisa anonim.'],
        ];

        foreach ($artikel as [$kategori, $judul, $isi]) {
            $this->jalankan(SimpanArtikelKb::class, ['kategori' => $kategori, 'judul' => $judul, 'isi' => $isi, 'terbit' => true]);
        }

        $tiket = [
            ['wali_santri', 'keuangan', 'Tagihan SPP dobel', 'Tagihan SPP bulan ini muncul dua kali di akun saya.'],
            ['wali_santri', 'akun', 'Tidak bisa masuk', 'Saya lupa kata sandi akun wali.'],
            ['wali_santri', 'kesantrian', 'Jadwal kunjungan', 'Kapan jadwal kunjungan wali bulan depan?'],
            ['ustadz', 'akademik', 'Nilai tidak tersimpan', 'Nilai harian kelas 7A tidak tersimpan setelah saya tekan simpan.'],
            ['ustadz', 'aplikasi', 'Absen wajah gagal', 'Absen wajah saya ditolak terus di luar area padahal saya di kantor.'],
            ['wali_kelas', 'akademik', 'Rapor belum bisa dirilis', 'Tombol rilis rapor tidak aktif untuk kelas saya.'],
            ['musyrif', 'kesantrian', 'Presensi asrama', 'Bagaimana mengoreksi presensi asrama yang salah input?'],
            ['bendahara', 'keuangan', 'Selisih kas', 'Ada selisih kas kecil hari ini, bagaimana mencatatnya?'],
            ['tendik', 'aplikasi', 'Cetak label QR ruang', 'Di mana mencetak label QR untuk ruangan baru?'],
            ['santri', 'lainnya', 'Buku perpustakaan hilang', 'Saya menghilangkan buku perpustakaan, apa yang harus dilakukan?'],
        ];

        foreach ($tiket as [$peran, $kategori, $judul, $isi]) {
            $user = User::query()->where('email', str_replace('_', '-', $peran).'@nuqth.test')->first();

            if ($user !== null) {
                $this->jalankan(AjukanTiket::class, ['kategori' => $kategori, 'judul' => $judul, 'isi' => $isi], Actor::fromUser($user));
            }
        }
    }

    private function surat(Unit $unit): void
    {
        $this->jalankan(SimpanTemplatSurat::class, ['kode' => 'SKS', 'nama' => 'Surat keterangan santri aktif', 'jenis' => 'keterangan_santri',
            'isi' => 'Yang bertanda tangan di bawah ini menerangkan bahwa {nama_santri} (NIS {nis}) adalah santri aktif {pondok}.']);
        $this->jalankan(SimpanTemplatSurat::class, ['kode' => 'UND', 'nama' => 'Undangan', 'jenis' => 'undangan',
            'isi' => 'Dengan hormat, kami mengundang Bapak/Ibu untuk hadir pada acara yang akan diselenggarakan.']);

        foreach ([['Kemenag Kota', 'Undangan rapat koordinasi pondok pesantren', 'penting'], ['Dinas Pendidikan', 'Pendataan EMIS semester genap', 'biasa'],
            ['Puskesmas Kecamatan', 'Jadwal imunisasi santri', 'biasa']] as $i => [$pengirim, $perihal, $sifat]) {
            $this->jalankan(CatatSuratMasuk::class, ['tanggal_terima' => today()->subDays(2 * $i + 1)->toDateString(), 'pengirim' => $pengirim, 'perihal' => $perihal,
                'sifat' => $sifat, 'unit_id' => $unit->id]);
        }

        foreach ([['UND', 'Wali santri kelas 7', 'Undangan rapat wali santri', true], ['SKT', 'Kepala KUA Kecamatan', 'Permohonan narasumber kajian', true],
            ['UND', 'Dewan guru', 'Undangan rapat evaluasi semester', false]] as [$kode, $tujuan, $perihal, $terbit]) {
            $id = (int) $this->jalankan(BuatSuratKeluar::class, ['kode' => $kode, 'tanggal' => today()->toDateString(), 'tujuan' => $tujuan, 'perihal' => $perihal,
                'isi' => 'Dengan hormat, sehubungan dengan kegiatan pondok, kami sampaikan hal berikut.', 'unit_id' => $unit->id])->data['id'];

            if ($terbit) {
                $this->jalankan(TerbitkanSuratKeluar::class, ['surat_keluar_id' => $id]);
            }
        }
    }

    private function sarpras(Unit $unit, User $admin): void
    {
        $ruang = Ruang::query()->withoutGlobalScopes()->where('unit_id', $unit->id)->orderBy('id')->limit(5)->get();

        if ($ruang->isEmpty()) {
            return;
        }

        $proyektor = (int) $this->jalankan(SimpanInventaris::class, ['kode' => 'INV-TMI-001', 'nama' => 'Proyektor', 'jumlah' => 2, 'kondisi' => 'baik',
            'ruang_id' => $ruang[0]->id, 'bisa_dipinjam' => true, 'unit_id' => $unit->id])->data['id'];
        $this->jalankan(SimpanInventaris::class, ['kode' => 'INV-TMI-002', 'nama' => 'Kipas angin dinding', 'jumlah' => 4, 'kondisi' => 'rusak_ringan',
            'ruang_id' => $ruang[0]->id, 'unit_id' => $unit->id]);
        $this->jalankan(SimpanInventaris::class, ['kode' => 'INV-TMI-003', 'nama' => 'Pengeras suara', 'jumlah' => 1, 'kondisi' => 'baik',
            'bisa_dipinjam' => true, 'unit_id' => $unit->id]);

        $laporan = [
            ['biasa', 'Lampu kelas mati', 'Dua lampu di bagian belakang kelas mati sejak kemarin.', $proyektor],
            ['biasa', 'Kipas angin berisik', 'Kipas angin berbunyi keras saat dinyalakan.', null],
            ['rahasia', 'Kunci lemari rusak', 'Kunci lemari arsip tidak bisa dikunci.', null],
            ['anonim', 'Keran air bocor', 'Keran di kamar mandi dekat kelas menetes terus.', null],
            ['anonim', 'Kaca jendela retak', 'Kaca jendela sisi kiri retak panjang.', null],
        ];

        foreach ($laporan as $i => [$mode, $judul, $uraian, $inventaris]) {
            $r = $ruang[$i % $ruang->count()];
            $input = ['mode' => $mode, 'judul' => $judul, 'uraian' => $uraian, 'inventaris_id' => $inventaris];

            // Anonim: lewat QR publik seperti santri/tamu; lainnya lewat panel.
            $mode === 'anonim'
                ? $this->jalankan(LaporKerusakan::class, [...$input, 'kode_lapor' => $r->kode_lapor], Actor::publik())
                : $this->jalankan(LaporKerusakan::class, [...$input, 'ruang_id' => $r->id, 'pelapor_nama' => $admin->name]);
        }

        $this->jalankan(SimpanJadwalPemeliharaan::class, ['nama' => 'Servis AC kantor', 'interval_hari' => 90, 'berikutnya' => today()->addDays(5)->toDateString(),
            'ruang_id' => $ruang[0]->id, 'pj_user_id' => $admin->id]);
        $this->jalankan(SimpanJadwalPemeliharaan::class, ['nama' => 'Kuras tandon air', 'interval_hari' => 30, 'berikutnya' => today()->subDays(2)->toDateString(),
            'pj_user_id' => $admin->id]);
    }

    private function bel(Unit $unit): void
    {
        $masuk = (int) $this->jalankan(SimpanSuaraBel::class, ['nama' => 'Masuk kelas (suara)', 'jenis' => 'tts', 'teks_tts' => 'Waktunya masuk kelas. Silakan menuju kelas masing-masing.'])->data['id'];
        $this->jalankan(SimpanSuaraBel::class, ['nama' => 'Istirahat (suara)', 'jenis' => 'tts', 'teks_tts' => 'Waktunya istirahat.']);

        $reguler = (int) $this->jalankan(SimpanProfilBel::class, ['nama' => 'Reguler', 'jenis' => 'reguler', 'unit_id' => $unit->id])->data['id'];
        $this->jalankan(AktifkanProfilBel::class, ['bel_profil_id' => $reguler]);
        // Sabtu–Kamis (Jumat libur).
        $this->jalankan(SimpanJadwalBel::class, ['bel_profil_id' => $reguler, 'hari' => [1, 2, 3, 4, 6, 7], 'baris' => [
            ['jam' => '07:00', 'label' => 'Masuk', 'bel_suara_id' => $masuk], ['jam' => '08:20', 'label' => 'Pergantian jam ke-3'],
            ['jam' => '09:40', 'label' => 'Istirahat', 'teks_tts' => 'Waktunya istirahat.'], ['jam' => '10:00', 'label' => 'Masuk setelah istirahat', 'bel_suara_id' => $masuk],
            ['jam' => '11:50', 'label' => 'Persiapan salat Dzuhur'], ['jam' => '13:30', 'label' => 'Pulang ke asrama'],
        ]]);

        $ramadhan = (int) $this->jalankan(SimpanProfilBel::class, ['nama' => 'Ramadhan', 'jenis' => 'ramadhan', 'unit_id' => $unit->id])->data['id'];
        $this->jalankan(SimpanJadwalBel::class, ['bel_profil_id' => $ramadhan, 'hari' => [1, 2, 3, 4, 6, 7], 'baris' => [
            ['jam' => '08:00', 'label' => 'Masuk'], ['jam' => '11:30', 'label' => 'Pulang ke asrama'],
        ]]);
    }

    private function alumni(): void
    {
        $data = [
            ['Ahmad Fauzi', 2022, 'kuliah', 'Universitas Al-Azhar', 'Kairo', true], ['Muhammad Rizki', 2022, 'bekerja', 'Bank Syariah', 'Jakarta', true],
            ['Abdullah Faqih', 2023, 'kuliah', 'UIN Syarif Hidayatullah', 'Tangerang Selatan', true], ['Hasan Basri', 2023, 'mengabdi', 'Pondok cabang', 'Cianjur', false],
            ['Umar Faruq', 2023, 'wirausaha', 'Toko kitab daring', 'Bogor', true], ['Zaid Ramadhan', 2024, 'kuliah', 'IPB University', 'Bogor', true],
            ['Yusuf Hidayat', 2024, 'kuliah', 'Universitas Islam Madinah', 'Madinah', false], ['Ilham Maulana', 2024, 'bekerja', 'Lembaga zakat', 'Depok', true],
            ['Fikri Haikal', 2025, 'mengabdi', 'Pondok pusat', 'Bogor', true], ['Rafi Akbar', 2025, 'kuliah', 'UNPAD', 'Bandung', false],
            ['Naufal Hakim', 2025, 'lainnya', null, 'Sukabumi', false], ['Daffa Pratama', 2025, 'kuliah', 'UI', 'Depok', true],
        ];

        foreach ($data as $i => [$nama, $angkatan, $kegiatan, $instansi, $kota, $tampil]) {
            $this->jalankan(SimpanAlumni::class, ['nama' => $nama, 'angkatan' => $angkatan, 'kegiatan' => $kegiatan, 'instansi' => $instansi, 'kota' => $kota,
                'tampil_direktori' => $tampil, 'phone' => sprintf('62812990000%02d', $i + 1)]);
        }

        $this->jalankan(SimpanInfoAlumni::class, ['jenis' => 'beasiswa', 'judul' => 'Beasiswa studi Timur Tengah', 'isi' => 'Pendaftaran beasiswa dibuka hingga akhir bulan depan. Hubungi bagian humas.', 'terbit' => true]);
        $this->jalankan(SimpanInfoAlumni::class, ['jenis' => 'kegiatan', 'judul' => 'Reuni akbar alumni', 'isi' => 'Reuni akbar diselenggarakan pada liburan semester di aula pondok.', 'terbit' => true]);
    }

    private function lainLain(): void
    {
        $p = (int) $this->jalankan(SimpanPengumuman::class, ['judul' => 'Libur akhir semester', 'isi' => 'Libur akhir semester dimulai pekan depan. Santri dijemput sesuai jadwal kamar.',
            'target' => ['peran' => ['ustadz', 'wali_kelas', 'musyrif', 'santri', 'wali_santri']], 'kanal' => ['inapp'], 'tampil_layar' => true])->data['id'];
        $this->jalankan(TerbitkanPengumuman::class, ['pengumuman_id' => $p]);

        foreach ([['Bapak Sulaiman', 'Menjenguk anak', 2], ['Ibu Aminah', 'Mengantar perlengkapan', 1], ['Kurir ekspedisi', 'Mengantar paket kantor', 1]] as [$nama, $perlu, $jumlah]) {
            $this->jalankan(CatatTamu::class, ['nama' => $nama, 'keperluan' => $perlu, 'jumlah_orang' => $jumlah]);
        }
    }

    /**
     * @param  class-string  $action
     * @param  array<string, mixed>  $input
     */
    private function jalankan(string $action, array $input, ?Actor $actor = null): ActionResult
    {
        $hasil = $this->runner->run(app($action), $actor ?? $this->admin, $input);

        if (! $hasil->isOk()) {
            throw new RuntimeException("DemoLayananSeeder: {$action} gagal — {$hasil->message}");
        }

        return $hasil;
    }
}
