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
     * @return array<string, array{judul: string, ringkas: string, zona: string, peran: list<string>, izin?: string, url?: string, langkah: list<array{target?: string, target_hp?: string, pilih?: string, judul: string, isi: string}>}>
     */
    public static function semua(): array
    {
        $santri = mb_strtolower(istilah('santri'));
        $wali = mb_strtolower(istilah('wali'));

        $shell = [
            ['target' => 'shell-tab', 'target_hp' => 'shell-navbawah', 'judul' => 'Pindah antarbagian',
                'isi' => 'Tab pil di atas membuka menu tiap bagian: Akademik, Pembinaan, Keuangan, SDM & Layanan, serta AI & Sistem. Di HP, pakai tombol Menu di kapsul bawah.'],
            ['pilih' => '.fi-sidebar-nav', 'judul' => 'Rel menu', 'isi' => 'Klik ikon di sisi kiri untuk membuka menu bagian itu. Menunya dibagi per kelompok yang bisa dibuka dan ditutup, dan kotak Cari menu menemukan menu di semua bagian.'],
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
            // Tahap 13C: peran layanan yang belum punya tur utama. Langkah yang targetnya tidak tampil dilewati.
            'umum' => [
                'judul' => 'Tur Pengenalan Aplikasi', 'ringkas' => 'Ringkasan hari ini, menu, pencarian, dan panduan.',
                'zona' => 'admin', 'peran' => ['psikolog', 'petugas_uks', 'pustakawan', 'tendik', 'kesekretariatan'], 'url' => '/admin',
                'langkah' => [
                    ['target' => 'ringkasan-sapaan', 'judul' => 'Selamat datang', 'isi' => 'Halaman ini merangkum pekerjaan Anda hari ini.'],
                    ['target' => 'ringkasan-kerja', 'judul' => 'Yang perlu dikerjakan', 'isi' => 'Pekerjaan yang menunggu Anda tampil di sini. Ketuk Buka untuk langsung ke datanya.'],
                    ['target' => 'ringkasan-akses', 'judul' => 'Akses cepat', 'isi' => 'Pintasan ke pekerjaan harian sesuai izin Anda.'],
                    ...$shell,
                ],
            ],
            // Tahap 12F-1: tur kasir (dimulai di halaman Kasir Koperasi); langkah yang targetnya tidak tampil dilewati.
            'kasir_koperasi' => [
                'judul' => 'Tur Kasir Koperasi', 'ringkas' => 'Shift, pindai, keranjang, dan pembayaran.',
                'zona' => 'admin', 'peran' => [Peran::SUPER_ADMIN, 'bendahara', 'kasir_koperasi'], 'izin' => 'koperasi.kasir',
                'langkah' => [
                    ['target' => 'kasir-shift', 'judul' => 'Shift kasir', 'isi' => 'Buka shift dengan menghitung modal awal. Saat selesai, tutup shift dan hitung uang laci; bendahara memverifikasinya.'],
                    ['target' => 'kasir-pindai', 'judul' => 'Satu kotak pindai', 'isi' => 'Barcode barang langsung masuk keranjang. Kartu atau NIS menampilkan foto, saldo, dan sisa batas '.$santri.'. Kartu pegawai atau NIY menampilkan saldo pegawai.'],
                    ['target' => 'kasir-produk', 'judul' => 'Daftar barang', 'isi' => 'Barang tanpa barcode cukup diketuk. Stok yang tersisa tertulis di kartunya.'],
                    ['target' => 'kasir-santri', 'judul' => 'Cocokkan wajah', 'isi' => 'Bandingkan pas foto dengan pembawa kartu sebelum memotong saldo.'],
                    ['target' => 'kasir-bayar', 'judul' => 'Bayar', 'isi' => 'Pilih saldo atau tunai. Bila '.$santri.' memakai PIN, minta ia mengetiknya sendiri. PIN pegawai selalu wajib.'],
                ],
            ],
            // Tahap 12C-2: tur halaman event ujian. Tanpa url: dimulai di halaman event yang sedang dibuka; langkah yang
            // targetnya tidak ada di halaman itu dilewati mesin tur.
            'ujian_tulis' => [
                'judul' => 'Tur Ujian Tulis', 'ringkas' => 'Kesiapan, radar bentrok, jadwal, kursi, pengawas, naskah, hari-H, dan nilai.',
                'zona' => 'admin', 'peran' => [Peran::SUPER_ADMIN, 'mudir', 'admin_unit', 'wakil_kurikulum', 'wakil_kesiswaan', 'wakil_sarpras', 'wakil_humas'], 'izin' => 'ujian_event.kelola',
                'langkah' => [
                    ['target' => 'ujian-kesiapan', 'judul' => 'Skor kesiapan', 'isi' => 'Daftar periksa berbobot. Butir yang belum beres menunjukkan langkah berikutnya.'],
                    ['target' => 'ujian-radar', 'judul' => 'Radar bentrok', 'isi' => 'Merah wajib diselesaikan sebelum ujian berlangsung; kuning cukup diperiksa. Ketuk temuan untuk membuka barisnya.'],
                    ['target' => 'ujian-kisi-jadwal', 'judul' => 'Kisi jadwal', 'isi' => 'Hari × sesi × tingkat. Seret kartu atau pakai menu Pindahkan; jadwal yang dikunci tidak digeser generator.'],
                    ['target' => 'ujian-pratinjau', 'judul' => 'Pratinjau generator', 'isi' => 'Hasil susun otomatis tampil di sini dulu. Terapkan bila sudah sesuai.'],
                    ['target' => 'ujian-denah', 'judul' => 'Denah kursi', 'isi' => 'Pilih dua kursi untuk menukar. Putra dan putri tidak bisa ditukar silang.'],
                    ['target' => 'ujian-pengawas', 'judul' => 'Beban pengawas', 'isi' => 'Selisih beban tertinggi dan terendah dijaga sekecil mungkin. Cadangan dihitung setengah beban.'],
                    ['target' => 'ujian-naskah', 'judul' => 'Alur naskah', 'isi' => 'Penyusun, penelaah, tenggat, dan status tiap naskah. Berkas hanya bisa diunduh lewat tautan sementara.'],
                    ['target' => 'ujian-amplop', 'judul' => 'Amplop naskah', 'isi' => 'Rantai serah-terima amplop ber-QR dari segel sampai diterima kembali, lengkap dengan selisih jumlah.'],
                    ['target' => 'ujian-hari-h', 'judul' => 'Command Center', 'isi' => 'Ubin tiap ruang: hadir/total, pengawas, amplop, berita acara, dan insiden. Diperbarui berkala.'],
                    ['target' => 'ujian-nilai-jadwal', 'judul' => 'Pilih mapel', 'isi' => 'Status koreksi tiap jadwal. Pilih satu untuk mengisi nilai.'],
                    ['target' => 'ujian-nilai-grid', 'judul' => 'Grid nilai', 'isi' => 'Ketik nilai atau impor Excel, lalu kunci. Statistik dan analisis butir muncul setelahnya.'],
                ],
            ],
            'ujian_lisan' => [
                'judul' => 'Tur Ujian Lisan', 'ringkas' => 'Pengaturan, template, pos, kelompok, rotasi, penguji, antrean, dan rekap.',
                'zona' => 'admin', 'peran' => [Peran::SUPER_ADMIN, 'mudir', 'admin_unit', 'wakil_kurikulum', 'wakil_kesiswaan', 'wakil_sarpras', 'wakil_humas'], 'izin' => 'ujian_lisan.kelola',
                'langkah' => [
                    ['target' => 'lisan-atur', 'judul' => 'Hari & sesi', 'isi' => 'Tentukan hari ujian, slot sesi, dan jeda antargiliran.'],
                    ['target' => 'lisan-template', 'judul' => 'Template penilaian', 'isi' => 'Aspek (boleh bernama Arab), skala 3–8, dan predikat. Nilai akhir = rata-rata aspek × 10.'],
                    ['target' => 'lisan-pos', 'judul' => 'Pos ujian', 'isi' => 'Satu pos untuk satu mata uji putra atau putri, dengan 1–3 penguji.'],
                    ['target' => 'lisan-kelompok', 'judul' => 'Kelompok', 'isi' => 'Dibagi merata per kelas. Pindahkan anggota sebelum penilaian dimulai bila perlu.'],
                    ['target' => 'lisan-rotasi', 'judul' => 'Rotasi', 'isi' => 'Tiap kelompok menempuh setiap pos tepat sekali dan tidak pernah di dua tempat sekaligus.'],
                    ['target' => 'lisan-penguji', 'judul' => 'Penguji', 'isi' => 'Pengampu diutamakan, satu ketua per pos per hari. '.istilah('santri').' senior boleh menjadi anggota.'],
                    ['target' => 'lisan-antrean', 'judul' => 'Antrean', 'isi' => 'Pantau giliran tiap majelis secara langsung; layar ruang tunggu diatur dari tombol di atas.'],
                    ['target' => 'lisan-rekap', 'judul' => 'Rekap & finalisasi', 'isi' => 'Koreksi ketua, impor rekap kertas, lalu finalkan majelis.'],
                ],
            ],
            'ujian_tugas' => [
                'judul' => 'Tur Tugas, Honor & Cetak', 'ringkas' => 'Pembagian tugas, estimasi honor, nilai gabungan, dan pusat cetak.',
                'zona' => 'admin', 'peran' => [Peran::SUPER_ADMIN, 'mudir', 'admin_unit', 'wakil_kurikulum', 'wakil_kesiswaan', 'wakil_sarpras', 'wakil_humas'], 'izin' => 'ujian_event.kelola',
                'langkah' => [
                    ['target' => 'ujian-tugas', 'judul' => 'Pembagian tugas', 'isi' => 'Kebutuhan orang per hari dan petugasnya. Isi otomatis membagi merata; isian manual tidak tertimpa.'],
                    ['target' => 'ujian-honor', 'judul' => 'Estimasi honor', 'isi' => 'Bruto per orang dan draf RAB. Bukan dokumen pembayaran: pajak dan kuitansi tetap di modul Keuangan.'],
                    ['target' => 'ujian-gabungan', 'judul' => 'Nilai gabungan', 'isi' => 'Tulis, lisan, dan CBT digabung berbobot lalu dikirim ke lembar nilai rombel yang tepat.'],
                    ['target' => 'ujian-cetak-rincian', 'judul' => 'Rincian cetak', 'isi' => 'Pilih rombel, hari, atau majelis untuk dokumen yang membutuhkannya.'],
                    ['target' => 'ujian-cetak', 'judul' => 'Katalog dokumen', 'isi' => 'Unduh PDF atau Excel. Setiap unduhan tercatat di log audit.'],
                ],
            ],
            // Tahap 12D-1: tur analitik (dimulai di halaman Analitik Hasil Belajar).
            'analitik' => [
                'judul' => 'Tur Analitik Hasil Belajar', 'ringkas' => 'Jalur, KPI, EWS, profil per '.$santri.', dan cetak ber-QR.',
                'zona' => 'admin', 'peran' => [Peran::SUPER_ADMIN, 'mudir', 'admin_unit', 'wakil_kurikulum', 'wali_kelas'], 'izin' => 'analitik.view',
                'langkah' => [
                    ['target' => 'analitik-jalur', 'judul' => 'Pilih jalur', 'isi' => 'Pondok TMI dan Formal dianalisis terpisah karena skala semesternya berbeda.'],
                    ['target' => 'analitik-cetak', 'judul' => 'Cetak laporan', 'isi' => 'PDF laporan lembaga memuat QR verifikasi ANL. Data sementara ditandai jelas.'],
                    ['target' => 'analitik-profil', 'judul' => 'Profil per '.$santri, 'isi' => 'Pilih rombel lalu '.$santri.' untuk tren, radar rumpun, dan riwayat peringatan dini.'],
                ],
            ],
            'wali' => [
                'judul' => 'Tur Portal '.istilah('wali'), 'ringkas' => 'Kehadiran, hafalan, tagihan, dan bantuan.',
                'zona' => 'portal', 'peran' => ['wali_santri'], 'url' => '/portal',
                'langkah' => [
                    ['target' => 'portal-kepala', 'judul' => 'Assalamu‘alaikum', 'isi' => 'Nama dan kelas ananda tampil di sini. Bila punya lebih dari satu anak, pilih di bawah sapaan.'],
                    ['target' => 'portal-ringkas', 'judul' => 'Ringkasan ananda', 'isi' => 'Kehadiran, capaian hafalan, dan tagihan terbaru dalam satu layar.'],
                    ['target' => 'portal-navbawah', 'judul' => 'Menu bawah', 'isi' => 'Pindah ke Kehadiran, Hafalan, Tagihan, dan Pesan dengan satu ketukan.'],
                    ['target' => 'portal-dokumen', 'judul' => 'Rapor ber-QR', 'isi' => 'Di menu Nilai, unduh rapor, ASTS, KHS, dan profil perkembangan yang sudah diterbitkan. Pindai QR-nya untuk memeriksa keaslian.'],
                    ['target' => 'portal-bantuan', 'judul' => 'Butuh bantuan?', 'isi' => 'Tanya Pemandu AI, ulangi tur ini, atau kirim tiket bantuan ke pondok.'],
                ],
            ],
            // Tahap 12E-1: langkah yang targetnya tidak ada di halaman yang sedang dibuka dilewati mesin tur.
            'potensi' => [
                'judul' => 'Tur Analisis Potensi', 'ringkas' => 'Sesi angket, rekap kelas, hasil individu, dan kelompok belajar.',
                'zona' => 'admin', 'peran' => [Peran::SUPER_ADMIN, 'mudir', 'admin_unit', 'konselor', 'wali_kelas', 'musyrif', 'psikolog'], 'izin' => 'potensi.view',
                'langkah' => [
                    ['target' => 'potensi-saring', 'judul' => 'Pilih cakupan', 'isi' => 'Saring dasbor menurut unit atau kelas.'],
                    ['target' => 'potensi-kpi', 'judul' => 'Angka utama', 'isi' => 'Yang dihitung adalah hasil terbaru tiap '.$santri.' pada tahun ajaran aktif.'],
                    ['target' => 'potensi-sebaran', 'judul' => 'Sebaran kecerdasan', 'isi' => 'Rata-rata, jumlah dominan, perbandingan putra-putri, dan progres kelas.'],
                    ['target' => 'potensi-aksi', 'judul' => 'Kelola sesi', 'isi' => 'Buka atau tutup sesi, ketik angket kertas, dan impor hasil lama.'],
                    ['target' => 'potensi-tab', 'judul' => 'Monitor, rekap, kualitas', 'isi' => 'Pantau peserta, baca heatmap kelas, dan periksa mutu butir.'],
                    ['target' => 'potensi-cetak', 'judul' => 'Cetak & ekspor', 'isi' => 'Pilih satu kelas untuk mencetak rekap, laporan sekelas, angket kertas, dan kartu akses.'],
                    ['target' => 'potensi-pdf', 'judul' => 'Laporan individu', 'isi' => 'Unduh laporan PDF ber-QR untuk orang tua.'],
                    ['target' => 'potensi-persetujuan', 'judul' => 'Persetujuan', 'isi' => 'EQ, SQ, IQ, dan penalaran terkunci sampai '.mb_strtolower(istilah('wali')).' menyetujui. Formulir kertas dicatat di sini.'],
                    ['target' => 'potensi-iq', 'judul' => 'Hasil psikolog', 'isi' => 'BK mencocokkan dengan PDF asli, lalu menulis ringkasan tanpa angka untuk wali kelas.'],
                    ['target' => 'potensi-profil', 'judul' => 'Profil terpadu', 'isi' => 'Profil disusun sebagai draf. Setelah disetujui BK, profil bisa dicetak dan dibaca wali kelas.'],
                    ['target' => 'potensi-kelompok-atur', 'judul' => 'Bagi kelompok', 'isi' => 'Pilih kelas dan cara membagi, lalu tekan Bagi kelompok.'],
                    ['target' => 'potensi-kelompok-simpan', 'judul' => 'Simpan', 'isi' => 'Kelompok tersimpan bisa dibuka lagi, diekspor, dan disalin ke WhatsApp.'],
                ],
            ],
            // Tahap 12E-3.
            'kepribadian' => [
                'judul' => 'Tur Laporan Kepribadian', 'ringkas' => 'Catatan pembina, pratinjau, penerbitan, dan cetak sekelas.',
                'zona' => 'admin', 'peran' => [Peran::SUPER_ADMIN, 'mudir', 'admin_unit', 'wakil_kesiswaan', 'wali_kelas', 'musyrif'], 'izin' => 'kepribadian.view',
                'langkah' => [
                    ['target' => 'kepribadian-saring', 'judul' => 'Pilih kelas', 'isi' => 'Daftar hanya memuat kelas dan '.$santri.' dalam tanggung jawab Anda.'],
                    ['target' => 'kepribadian-daftar', 'judul' => 'Isi catatan', 'isi' => 'Tekan Isi catatan pada tiap baris. Angka kehadiran, tahfidz, dan prestasi terisi sendiri.'],
                    ['target' => 'kepribadian-aksi', 'judul' => 'Terbitkan dan cetak', 'isi' => 'Setelah terbit, isi laporan dibekukan dan '.mb_strtolower(istilah('wali')).' dapat mengunduhnya di Portal.'],
                ],
            ],
            // Tahap 12G-1. Tur amanah tanpa url: halamannya hanya ada untuk akun yang terhubung ke data pegawai.
            'organisasi' => [
                'judul' => 'Tur Bagan Organisasi', 'ringkas' => 'Masa khidmat, bagan pengurus, dan tupoksi.',
                'zona' => 'admin', 'peran' => [Peran::SUPER_ADMIN, 'mudir', 'admin_unit', 'kesekretariatan'], 'izin' => 'organisasi.kelola', 'url' => '/admin/organisasi/bagan',
                'langkah' => [
                    ['target' => 'organisasi-masa', 'judul' => 'Pilih masa khidmat', 'isi' => 'Bagan tersimpan per masa khidmat, untuk pondok dan tiap unit. Masa lama tetap bisa dilihat.'],
                    ['target' => 'organisasi-bagan', 'judul' => 'Bagan pengurus', 'isi' => 'Ketuk satu jabatan untuk membaca tupoksinya. Posisi kosong dan rangkap jabatan diberi tanda.'],
                    ...$shell,
                ],
            ],
            'amanah' => [
                'judul' => 'Tur Amanah & SOP Saya', 'ringkas' => 'Jabatan, tupoksi, dan SOP yang perlu Anda baca.',
                'zona' => 'admin', 'peran' => [Peran::SUPER_ADMIN, 'mudir', 'admin_unit', 'wakil_kurikulum', 'wakil_kesiswaan', 'wakil_sarpras', 'wakil_humas', 'ustadz', 'wali_kelas', 'musyrif', 'konselor', 'bendahara', 'kasir_koperasi'], 'izin' => 'organisasi.view',
                'langkah' => [
                    ['target' => 'amanah-jabatan', 'judul' => 'Jabatan Anda', 'isi' => 'Jabatan utama dan rangkap jabatan di masa khidmat ini. Buka untuk membaca tugas, wewenang, dan tanggung jawabnya.'],
                    ['target' => 'amanah-sop', 'judul' => 'SOP Anda', 'isi' => 'Buka SOP, baca sampai selesai, lalu tekan Saya sudah membaca dan memahami. Versi baru perlu dikonfirmasi lagi.'],
                ],
            ],
            // Tahap 12G-2.
            'surat_resmi' => [
                'judul' => 'Tur Surat Resmi', 'ringkas' => 'Kop per penerbit, membuat surat, dan pengesahan.',
                'zona' => 'admin', 'peran' => [Peran::SUPER_ADMIN, 'admin_unit', 'kesekretariatan'], 'izin' => 'surat_resmi.kelola', 'url' => '/admin/surat/resmi',
                'langkah' => [
                    ['target' => 'surat-kop', 'judul' => 'Kop dan nomor', 'isi' => 'Lengkapi kop, logo, kode, dan penandatangan tiap penerbit sebelum membuat surat pertama.'],
                    ['target' => 'surat-buat', 'judul' => 'Buat surat', 'isi' => 'Surat disimpan sebagai draf. Periksa pratinjaunya, lalu ajukan. Nomor dan QR terbit saat disahkan orang lain.'],
                    ...$shell,
                ],
            ],
            'surat_saya' => [
                'judul' => 'Tur Surat & Disposisi Saya', 'ringkas' => 'Disposisi untuk Anda dan surat amanah.',
                'zona' => 'admin', 'peran' => [Peran::SUPER_ADMIN, 'mudir', 'admin_unit', 'wakil_kurikulum', 'wakil_kesiswaan', 'wakil_sarpras', 'wakil_humas', 'ustadz', 'wali_kelas', 'musyrif', 'konselor', 'bendahara', 'kasir_koperasi'], 'izin' => 'organisasi.view',
                'langkah' => [
                    ['target' => 'surat-disposisi', 'judul' => 'Disposisi', 'isi' => 'Baca suratnya, lalu teruskan ke pegawai lain atau catat tindak lanjutnya sampai selesai.'],
                    ['target' => 'surat-spa', 'judul' => 'Surat amanah', 'isi' => 'SPA yang sudah disahkan bisa Anda buka dan unduh di sini.'],
                ],
            ],
            'alumni' => [
                'judul' => 'Tur Portal Alumni', 'ringkas' => 'Berkas digital, ijazah, dan tracer study.',
                'zona' => 'portal', 'peran' => ['alumni'], 'url' => '/portal',
                'langkah' => [
                    ['target' => 'portal-kepala', 'judul' => 'Assalamu‘alaikum', 'isi' => 'Ini beranda portal alumni.'],
                    ['target' => 'portal-ringkas', 'judul' => 'Data alumni', 'isi' => 'Angkatan, tahun lulus, dan status ijazah Anda.'],
                    ['target' => 'portal-navbawah', 'judul' => 'Menu bawah', 'isi' => 'Buka Brankas Berkas, Ijazah, dan Tracer dari sini.'],
                    ['target' => 'portal-bantuan', 'judul' => 'Bantuan', 'isi' => 'Tanya Pemandu AI atau kirim tiket bantuan ke pondok.'],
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
            $skenario[$kunci] = ['judul' => $sk['judul'], 'versi' => self::VERSI, 'url' => isset($sk['url']) ? url($sk['url']) : null, 'langkah' => $sk['langkah']];
        }

        return ['skenario' => $skenario, 'progres' => route('tur.progres')];
    }

    public static function skrip(User $user, string $zona): string
    {
        $json = json_encode(self::data($user, $zona), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);

        return '<script type="application/json" id="nq-tur-data">'.$json.'</script>';
    }
}
