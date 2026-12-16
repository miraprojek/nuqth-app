<?php

namespace App\Api;

use App\Actions\Absensi\AjukanIzinSantri;
use App\Actions\Absensi\CatatAbsensiHarian;
use App\Actions\Absensi\IsiJurnalMengajar;
use App\Actions\Akademik\Nilai\SimpanNilai;
use App\Actions\Cms\SimpanBerita;
use App\Actions\Keuangan\CatatBuktiTransfer;
use App\Actions\Keuangan\TerbitkanTagihanMassal;
use App\Actions\Komunikasi\Bantuan\BalasTiket;
use App\Actions\Komunikasi\Pengumuman\SimpanPengumuman;
use App\Actions\Komunikasi\Pesan\KirimPesan;
use App\Actions\Santri\BuatSantri;
use App\Actions\Santri\UbahSantri;
use App\Actions\Sarpras\TanganiKerusakan;
use App\Actions\Spmb\CatatNilaiTesSpmb;
use App\Actions\Surat\BuatSuratKeluar;
use App\Actions\Tahfidz\CatatSetoranHafalan;
use App\Http\Controllers\Api\V1\AkademikController as Ak;
use App\Http\Controllers\Api\V1\KeuanganController as Ku;
use App\Http\Controllers\Api\V1\KomunikasiController as Ko;
use App\Http\Controllers\Api\V1\NotifikasiController as No;
use App\Http\Controllers\Api\V1\PembinaanController as Pb;
use App\Http\Controllers\Api\V1\SantriController as Sa;
use App\Http\Controllers\Api\V1\SarprasController as Sp;
use App\Http\Controllers\Api\V1\SpmbController as Sm;
use App\Http\Controllers\Api\V1\UmumController as Um;

/**
 * Daftar endpoint REST API v1 (`/api/v1`, SPEC §12, D-124). Rute, OpenAPI, dan tes kontrak dibaca dari sini.
 */
final class Katalog
{
    public const VERSI = '1.0.0';

    /** @var array<string, array{0: string, 1: string}> */
    private const HALAMAN = ['per_page' => ['integer', 'Jumlah per halaman, 1–100 (bawaan 25).'], 'cursor' => ['string', 'Kursor dari `meta.next_cursor`.']];

    /** @return list<Endpoint> */
    public static function semua(): array
    {
        $h = self::HALAMAN;

        return [
            // ── Umum
            new Endpoint('me', 'GET', 'me', [Um::class, 'me'], null, 'Umum', 'Informasi token yang dipakai', 'Skop, masa berlaku, dan pemilik token. Tidak butuh skop.', 'TokenSaya'),
            new Endpoint('dasbor', 'GET', 'dasbor', [Um::class, 'dasbor'], 'dashboard:read', 'Umum', 'Ringkasan angka pondok', 'Angka dalam cakupan unit pemilik token + Rapor Pondok terakhir (8 indikator).', 'Dasbor'),
            new Endpoint('antrean', 'GET', 'antrean', [Um::class, 'antrean'], 'antrean:read', 'Umum', 'Yang perlu dikerjakan', 'Hitungan antrean kerja (checker) yang berlaku bagi pemilik token, dengan lampu merah/kuning/hijau.', 'Antrean', koleksi: true),
            new Endpoint('laporan.kehadiran', 'GET', 'laporan/kehadiran', [Um::class, 'laporanKehadiran'], 'laporan:read', 'Umum', 'Rekap kehadiran harian per kelas', 'Rentang maksimal 62 hari. Bawaan: 30 hari terakhir.', 'RekapKehadiranKelas', true,
                ['filter[mulai]' => ['date', 'Tanggal awal (Y-m-d).'], 'filter[selesai]' => ['date', 'Tanggal akhir (Y-m-d).'], 'filter[kelas_id]' => ['integer', 'Hanya satu kelas.'], 'filter[unit_id]' => ['integer', 'Hanya satu unit.']]),
            new Endpoint('sistem.status', 'GET', 'sistem/status', [Um::class, 'status'], 'sistem:read', 'Umum', 'Status sistem', 'Versi API, waktu server, dan modul yang aktif.', 'StatusSistem'),
            new Endpoint('pegawai.index', 'GET', 'pegawai', [Um::class, 'pegawai'], 'kepegawaian:read', 'Umum', 'Daftar pegawai', 'Tanpa NIK, rekening, atau kontak pribadi.', 'Pegawai', true,
                ['filter[unit_id]' => ['integer', 'Unit.'], 'filter[jenis]' => ['string', 'Jenis pegawai.'], 'filter[aktif]' => ['boolean', '1 = hanya aktif.'], 'search' => ['string', 'Nama atau NIY.']] + $h),

            // ── Santri
            new Endpoint('santri.index', 'GET', 'santri', [Sa::class, 'index'], 'santri:read', 'Santri', 'Daftar santri', 'Contoh: `GET /santri?filter[kelas_id]=5&search=ahmad`.', 'Santri', true,
                ['filter[kelas_id]' => ['integer', 'Kelas.'], 'filter[unit_id]' => ['integer', 'Unit.'], 'filter[status]' => ['string', 'aktif|cuti|mutasi_keluar|lulus|keluar (bawaan semua).'], 'search' => ['string', 'Nama, NIS, atau NISN.']] + $h),
            new Endpoint('santri.show', 'GET', 'santri/{santri}', [Sa::class, 'show'], 'santri:read', 'Santri', 'Rincian santri & wali', 'Kontak wali dimasking kecuali token juga berskop `wali:read_contact` (sensitif, tercatat di audit). NIK hanya 4 digit akhir.', 'SantriRinci', skopOpsional: ['wali:read_contact']),
            new Endpoint('santri.store', 'POST', 'santri', [Sa::class, 'store'], 'santri:write', 'Santri', 'Tambah santri', 'Menjalankan Action `BuatSantri` (validasi & audit sama dengan panel).', 'Santri', action: BuatSantri::class, dryRun: true, status: 201),
            new Endpoint('santri.update', 'PATCH', 'santri/{santri}', [Sa::class, 'update'], 'santri:write', 'Santri', 'Ubah santri', 'Kirim hanya kolom yang berubah; kolom lain dilengkapi dari data lama.', 'Santri', action: UbahSantri::class, badanKecuali: ['santri_id'], dryRun: true),

            // ── Akademik
            new Endpoint('kelas.index', 'GET', 'kelas', [Ak::class, 'kelas'], 'akademik:read', 'Akademik', 'Daftar kelas', null, 'Kelas', true, ['filter[unit_id]' => ['integer', 'Unit.'], 'filter[tahun_ajaran_id]' => ['integer', 'Tahun ajaran (bawaan: aktif).']] + $h),
            new Endpoint('mapel.index', 'GET', 'mapel', [Ak::class, 'mapel'], 'akademik:read', 'Akademik', 'Daftar mata pelajaran', null, 'Mapel', true, ['filter[unit_id]' => ['integer', 'Unit.']] + $h),
            new Endpoint('jadwal.index', 'GET', 'jadwal', [Ak::class, 'jadwal'], 'akademik:read', 'Akademik', 'Jadwal pelajaran', null, 'Jadwal', true, ['filter[kelas_id]' => ['integer', 'Kelas.'], 'filter[hari]' => ['string', 'senin…ahad.']] + $h),
            new Endpoint('absensi.harian.index', 'GET', 'absensi/harian', [Ak::class, 'absensiHarian'], 'akademik:read', 'Akademik', 'Absensi harian', null, 'AbsensiHarian', true,
                ['filter[tanggal]' => ['date', 'Tanggal (bawaan hari ini).'], 'filter[kelas_id]' => ['integer', 'Kelas.'], 'filter[santri_id]' => ['integer', 'Santri.'], 'filter[status]' => ['string', 'hadir|sakit|izin|alpa|dispensasi.']] + $h),
            new Endpoint('absensi.harian.store', 'POST', 'absensi/harian', [Ak::class, 'catatAbsensiHarian'], 'absensi:write', 'Akademik', 'Catat absensi harian satu kelas', 'Memicu notifikasi ke wali (alpa/sakit), sehingga `Idempotency-Key` wajib.', null, action: CatatAbsensiHarian::class, badanKecuali: ['entri.*.bukti'], idempoten: true, dryRun: true, status: 201),
            new Endpoint('jurnal_mengajar.store', 'POST', 'jurnal-mengajar', [Ak::class, 'isiJurnal'], 'jurnal_mengajar:write', 'Akademik', 'Isi jurnal mengajar', null, 'JurnalMengajar', action: IsiJurnalMengajar::class, dryRun: true, status: 201),
            new Endpoint('nilai.store', 'POST', 'nilai', [Ak::class, 'simpanNilai'], 'nilai:write', 'Akademik', 'Simpan nilai (grid)', 'Nilai yang sudah difinalkan/terkunci ditolak.', null, action: SimpanNilai::class, dryRun: true, status: 201),

            // ── Pembinaan
            new Endpoint('tahfidz.setoran.index', 'GET', 'tahfidz/setoran', [Pb::class, 'setoran'], 'tahfidz:read', 'Pembinaan', 'Riwayat setoran hafalan', null, 'SetoranHafalan', true,
                ['filter[santri_id]' => ['integer', 'Santri.'], 'filter[halaqah_id]' => ['integer', 'Halaqah.'], 'filter[mulai]' => ['date', 'Sejak tanggal.'], 'filter[selesai]' => ['date', 'Sampai tanggal.']] + $h),
            new Endpoint('tahfidz.setoran.store', 'POST', 'tahfidz/setoran', [Pb::class, 'catatSetoran'], 'tahfidz:write', 'Pembinaan', 'Catat setoran hafalan', null, null, action: CatatSetoranHafalan::class, dryRun: true, status: 201),
            new Endpoint('izin_santri.index', 'GET', 'izin-santri', [Pb::class, 'izin'], 'asrama:read', 'Pembinaan', 'Daftar izin santri', null, 'IzinSantri', true, ['filter[status]' => ['string', 'Status izin.'], 'filter[santri_id]' => ['integer', 'Santri.']] + $h),
            new Endpoint('izin_santri.store', 'POST', 'izin-santri', [Pb::class, 'ajukanIzin'], 'asrama:write', 'Pembinaan', 'Ajukan izin santri', 'Izin masuk antrean keputusan musyrif/petugas.', 'IzinSantri', action: AjukanIzinSantri::class, dryRun: true, status: 201),
            new Endpoint('asrama.kamar.index', 'GET', 'asrama/kamar', [Pb::class, 'kamar'], 'asrama:read', 'Pembinaan', 'Daftar kamar asrama', null, 'Kamar', true, ['filter[gedung_id]' => ['integer', 'Gedung.']] + $h),
            new Endpoint('bk.pelanggaran.index', 'GET', 'bk/pelanggaran', [Pb::class, 'pelanggaran'], 'bk:read', 'Pembinaan', 'Catatan pelanggaran (sensitif)', 'Setiap akses tercatat di audit. Catatan konseling tidak pernah tersedia lewat API.', 'Pelanggaran', true, ['filter[santri_id]' => ['integer', 'Santri.']] + $h),
            new Endpoint('uks.kunjungan.index', 'GET', 'uks/kunjungan', [Pb::class, 'uks'], 'uks:read', 'Pembinaan', 'Kunjungan UKS (sensitif)', 'Setiap akses tercatat di audit.', 'KunjunganUks', true, ['filter[santri_id]' => ['integer', 'Santri.'], 'filter[tanggal]' => ['date', 'Tanggal datang.']] + $h),

            // ── Keuangan
            new Endpoint('tagihan.index', 'GET', 'tagihan', [Ku::class, 'tagihan'], 'keuangan:read', 'Keuangan', 'Daftar tagihan', 'Nominal dalam rupiah bulat.', 'Tagihan', true,
                ['filter[santri_id]' => ['integer', 'Santri.'], 'filter[status]' => ['string', 'Status tagihan.'], 'filter[periode]' => ['string', 'Periode, mis. 2026-12.'], 'filter[jatuh_tempo_sebelum]' => ['date', 'Jatuh tempo ≤ tanggal.']] + $h),
            new Endpoint('tagihan.pratinjau', 'POST', 'tagihan/pratinjau', [Ku::class, 'pratinjauTagihan'], 'tagihan:draft', 'Keuangan', 'Pratinjau tagihan massal', 'Selalu *dry run*: menghitung jumlah & total tanpa menyimpan. Penerbitan tetap lewat panel (R2).', 'PratinjauTagihan', action: TerbitkanTagihanMassal::class),
            new Endpoint('pembayaran.index', 'GET', 'pembayaran', [Ku::class, 'pembayaran'], 'keuangan:read', 'Keuangan', 'Daftar pembayaran', null, 'Pembayaran', true,
                ['filter[santri_id]' => ['integer', 'Santri.'], 'filter[mulai]' => ['date', 'Sejak tanggal.'], 'filter[selesai]' => ['date', 'Sampai tanggal.']] + $h),
            new Endpoint('bukti_transfer.index', 'GET', 'bukti-transfer', [Ku::class, 'buktiTransfer'], 'keuangan:read', 'Keuangan', 'Daftar bukti transfer', null, 'BuktiTransfer', true, ['filter[status]' => ['string', 'menunggu|diverifikasi|ditolak.'], 'filter[santri_id]' => ['integer', 'Santri.']] + $h),
            new Endpoint('bukti_transfer.store', 'POST', 'bukti-transfer', [Ku::class, 'ajukanBuktiTransfer'], 'pembayaran:verify_request', 'Keuangan', 'Ajukan bukti transfer untuk diverifikasi', 'Masuk antrean verifikasi bendahara; tidak langsung melunasi. `Idempotency-Key` wajib.', 'BuktiTransfer',
                action: CatatBuktiTransfer::class, badanKecuali: ['berkas_path', 'sumber'], idempoten: true, dryRun: true, status: 201),

            // ── SPMB
            new Endpoint('spmb.gelombang.index', 'GET', 'spmb/gelombang', [Sm::class, 'gelombang'], 'spmb:read', 'SPMB', 'Gelombang SPMB', null, 'GelombangSpmb', true, ['filter[aktif]' => ['boolean', '1 = hanya aktif.']] + $h),
            new Endpoint('spmb.pendaftar.index', 'GET', 'spmb/pendaftar', [Sm::class, 'pendaftar'], 'spmb:read', 'SPMB', 'Pendaftar SPMB', 'NIK tidak pernah dikirim. HP wali dimasking kecuali skop `wali:read_contact`.', 'PendaftarSpmb', true,
                ['filter[status]' => ['string', 'Status pendaftar.'], 'filter[gelombang_id]' => ['integer', 'Gelombang.'], 'search' => ['string', 'Nomor atau nama.']] + $h, skopOpsional: ['wali:read_contact']),
            new Endpoint('spmb.pendaftar.nilai', 'POST', 'spmb/pendaftar/{pendaftar}/nilai', [Sm::class, 'catatNilai'], 'spmb:write', 'SPMB', 'Catat nilai tes pendaftar', 'Kunci `nilai` = id komponen tes gelombang.', 'PendaftarSpmb', action: CatatNilaiTesSpmb::class, badanKecuali: ['spmb_pendaftar_id'], dryRun: true),

            // ── Komunikasi
            new Endpoint('pengumuman.index', 'GET', 'pengumuman', [Ko::class, 'pengumuman'], 'komunikasi:read', 'Komunikasi', 'Daftar pengumuman', null, 'Pengumuman', true, ['filter[status]' => ['string', 'Status.']] + $h),
            new Endpoint('pengumuman.store', 'POST', 'pengumuman', [Ko::class, 'simpanPengumuman'], 'pengumuman:draft', 'Komunikasi', 'Buat draf pengumuman', 'Hanya draf; penerbitan & broadcast WA tetap oleh manusia di panel.', 'Pengumuman', action: SimpanPengumuman::class, badanKecuali: ['pengumuman_id'], dryRun: true, status: 201),
            new Endpoint('tiket.index', 'GET', 'tiket', [Ko::class, 'tiket'], 'komunikasi:read', 'Komunikasi', 'Tiket bantuan', null, 'Tiket', true, ['filter[status]' => ['string', 'Status.']] + $h),
            new Endpoint('tiket.balasan', 'POST', 'tiket/{tiket}/balasan', [Ko::class, 'balasTiket'], 'tiket:answer', 'Komunikasi', 'Balas tiket', null, 'BalasanTiket', action: BalasTiket::class, badanKecuali: ['tiket_id'], dryRun: true, status: 201),
            new Endpoint('pesan.store', 'POST', 'pesan', [Ko::class, 'kirimPesan'], 'pesan:send', 'Komunikasi', 'Kirim pesan ke percakapan', 'Pemilik token harus anggota percakapan. `Idempotency-Key` wajib.', 'Pesan', action: KirimPesan::class, idempoten: true, status: 201),
            new Endpoint('surat.masuk.index', 'GET', 'surat/masuk', [Ko::class, 'suratMasuk'], 'surat:read', 'Komunikasi', 'Surat masuk', null, 'SuratMasuk', true, $h),
            new Endpoint('surat.keluar.index', 'GET', 'surat/keluar', [Ko::class, 'suratKeluar'], 'surat:read', 'Komunikasi', 'Surat keluar', null, 'SuratKeluar', true, ['filter[status]' => ['string', 'Status.']] + $h),
            new Endpoint('surat.keluar.store', 'POST', 'surat/keluar', [Ko::class, 'buatSuratKeluar'], 'surat:draft', 'Komunikasi', 'Buat draf surat keluar', 'Nomor surat diberikan saat diterbitkan di panel.', 'SuratKeluar', action: BuatSuratKeluar::class, badanKecuali: ['surat_keluar_id'], dryRun: true, status: 201),
            new Endpoint('berita.store', 'POST', 'berita', [Ko::class, 'simpanBerita'], 'cms:draft', 'Komunikasi', 'Buat draf berita website', 'Tanpa foto (unggah foto lewat panel). Penerbitan oleh manusia.', 'Berita', action: SimpanBerita::class, badanKecuali: ['berita_id', 'foto_asli'], dryRun: true, status: 201),

            // ── Sarpras
            new Endpoint('sarpras.kerusakan.index', 'GET', 'sarpras/laporan-kerusakan', [Sp::class, 'laporan'], 'sarpras:read', 'Sarpras', 'Laporan kerusakan', 'Identitas pelapor tidak disertakan.', 'LaporanKerusakan', true, ['filter[status]' => ['string', 'Status.'], 'filter[prioritas]' => ['string', 'Prioritas.']] + $h),
            new Endpoint('sarpras.kerusakan.tindakan', 'POST', 'sarpras/laporan-kerusakan/{laporan}/tindakan', [Sp::class, 'tangani'], 'sarpras:write', 'Sarpras', 'Tindak lanjut laporan kerusakan', 'aksi: tugaskan|kerjakan|selesai|tolak.', 'LaporanKerusakan', action: TanganiKerusakan::class, badanKecuali: ['laporan_kerusakan_id'], dryRun: true),

            // ── Integrasi: polling notifikasi (n8n)
            new Endpoint('notifikasi.ambil', 'POST', 'notifikasi/ambil', [No::class, 'ambil'], 'notifikasi:poll', 'Integrasi', 'Ambil notifikasi yang perlu dikirim', 'Mengambil (menyewa) baris kanal `api` selama 10 menit. Laporkan hasilnya ke `/notifikasi/{id}/hasil`; baris yang tidak dilaporkan kembali ke antrean setelah sewa habis. Contoh alur n8n: jadwal tiap menit → ambil → kirim lewat WA/Email → laporkan.', 'NotifikasiPoll', true,
                badan: ['jenis' => '?string[]', 'batas' => '?integer']),
            new Endpoint('notifikasi.hasil', 'POST', 'notifikasi/{notifikasi}/hasil', [No::class, 'hasil'], 'notifikasi:poll', 'Integrasi', 'Laporkan hasil pengiriman', 'status: terkirim|gagal. Gagal dicoba ulang otomatis (maks. 5 kali) dengan jeda bertambah.', 'NotifikasiLog',
                badan: ['status' => 'enum:terkirim|gagal', 'ref_penyedia' => '?string', 'galat' => '?string']),
            new Endpoint('notifikasi.log', 'GET', 'notifikasi/log', [No::class, 'log'], 'notifikasi:poll', 'Integrasi', 'Log hasil notifikasi kanal API', null, 'NotifikasiLog', true,
                ['filter[status]' => ['string', 'menunggu|terkirim|gagal|dilewati.'], 'filter[jenis]' => ['string', 'Kode jenis.'], 'filter[sejak]' => ['date', 'Dibuat sejak tanggal.']] + $h),
        ];
    }

    public static function cari(string $nama): ?Endpoint
    {
        foreach (self::semua() as $e) {
            if ($e->nama === $nama) {
                return $e;
            }
        }

        return null;
    }
}
