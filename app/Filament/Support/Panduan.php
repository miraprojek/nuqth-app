<?php

namespace App\Filament\Support;

use App\Filament\Pages\AbsenKelas;
use App\Filament\Pages\AbsenSaya;
use App\Filament\Pages\AbsensiPegawaiPage;
use App\Filament\Pages\AbsenWajahSaya;
use App\Filament\Pages\Agent\AntreanPersetujuanAgent;
use App\Filament\Pages\Agent\PemakaianAi;
use App\Filament\Pages\AnalitikHasilBelajar;
use App\Filament\Pages\CapaianKurikulum;
use App\Filament\Pages\DasborAlumni;
use App\Filament\Pages\InputNilai;
use App\Filament\Pages\IsiJurnal;
use App\Filament\Pages\JadwalKelas;
use App\Filament\Pages\KedatanganSantriPage;
use App\Filament\Pages\KelasKosongPengganti;
use App\Filament\Pages\KenaikanKelas;
use App\Filament\Pages\KetuntasanRemedial;
use App\Filament\Pages\Keuangan\BukuKasUmum;
use App\Filament\Pages\Keuangan\KasirKoperasi;
use App\Filament\Pages\Keuangan\LaporanKeuangan;
use App\Filament\Pages\Keuangan\LaporanKoperasi;
use App\Filament\Pages\Keuangan\PapanKendaliKeuangan;
use App\Filament\Pages\Keuangan\TutupBuku;
use App\Filament\Pages\LaporanKehadiranPage;
use App\Filament\Pages\ModulAktif;
use App\Filament\Pages\Mutu\AnalitikAkademikPage;
use App\Filament\Pages\Mutu\EvaluasiMudirPage;
use App\Filament\Pages\Mutu\KesiapanData;
use App\Filament\Pages\Mutu\RaporKinerja;
use App\Filament\Pages\Mutu\RaporPondokPage;
use App\Filament\Pages\NaskahSaya;
use App\Filament\Pages\Organisasi\AmanahSaya;
use App\Filament\Pages\Organisasi\BaganOrganisasi;
use App\Filament\Pages\Pembinaan\DasborPotensi;
use App\Filament\Pages\Pembinaan\HasilPotensi;
use App\Filament\Pages\Pembinaan\InstrumenPotensi;
use App\Filament\Pages\Pembinaan\IqEksternal;
use App\Filament\Pages\Pembinaan\JurnalKebiasaan;
use App\Filament\Pages\Pembinaan\KelompokPotensi;
use App\Filament\Pages\Pembinaan\LaporanKepribadian;
use App\Filament\Pages\Pembinaan\PersetujuanPotensi;
use App\Filament\Pages\Pembinaan\PresensiAsrama;
use App\Filament\Pages\Pembinaan\ProfilTerpadu;
use App\Filament\Pages\Pembinaan\ProgresTahfidz;
use App\Filament\Pages\Pembinaan\RekapDisiplin;
use App\Filament\Pages\Pembinaan\SesiPotensi;
use App\Filament\Pages\Pembinaan\SetoranHafalan;
use App\Filament\Pages\PengajuanIjazah;
use App\Filament\Pages\PengaturanIjazahPage;
use App\Filament\Pages\PengaturanPondok;
use App\Filament\Pages\PersetujuanDataWali;
use App\Filament\Pages\Pesan as HalamanPesan;
use App\Filament\Pages\PusatImpor;
use App\Filament\Pages\RaporKelas;
use App\Filament\Pages\RekapBolos;
use App\Filament\Pages\Ringkasan;
use App\Filament\Pages\SaldoSaya;
use App\Filament\Pages\SilabusTingkat;
use App\Filament\Pages\Surat\KopSurat;
use App\Filament\Pages\Surat\SuratSaya;
use App\Filament\Pages\TranskripNilai;
use App\Filament\Resources\AbsensiWajah\AbsensiWajahResource;
use App\Filament\Resources\AdministrasiUstadz\AdministrasiUstadzResource;
use App\Filament\Resources\AkreditasiButir\AkreditasiButirResource;
use App\Filament\Resources\Akun\AkunResource;
use App\Filament\Resources\Alumni\AlumniResource;
use App\Filament\Resources\AlumniInfo\AlumniInfoResource;
use App\Filament\Resources\AmbangPoin\AmbangPoinResource;
use App\Filament\Resources\Anggaran\AnggaranResource;
use App\Filament\Resources\ArsipIjazah\ArsipIjazahResource;
use App\Filament\Resources\AsetTetap\AsetTetapResource;
use App\Filament\Resources\AsramaGedung\AsramaGedungResource;
use App\Filament\Resources\AuditLogs\AuditLogResource;
use App\Filament\Resources\BankSoal\BankSoalResource;
use App\Filament\Resources\BelProfil\BelProfilResource;
use App\Filament\Resources\BelSuara\BelSuaraResource;
use App\Filament\Resources\Berita\BeritaResource;
use App\Filament\Resources\BidangStudi\BidangStudiResource;
use App\Filament\Resources\BosRealisasi\BosRealisasiResource;
use App\Filament\Resources\BtqLevel\BtqLevelResource;
use App\Filament\Resources\BuktiPotong\BuktiPotongResource;
use App\Filament\Resources\BuktiTransfer\BuktiTransferResource;
use App\Filament\Resources\BukuTamu\BukuTamuResource;
use App\Filament\Resources\CutiPengajuan\CutiPengajuanResource;
use App\Filament\Resources\Divisi\DivisiResource;
use App\Filament\Resources\DokumenResmi\DokumenResmiResource;
use App\Filament\Resources\Donasi\DonasiResource;
use App\Filament\Resources\Ekskul\EkskulResource;
use App\Filament\Resources\Evoting\EvotingResource;
use App\Filament\Resources\GajiKomponen\GajiKomponenResource;
use App\Filament\Resources\GajiPeriode\GajiPeriodeResource;
use App\Filament\Resources\GaleriPondok\GaleriPondokResource;
use App\Filament\Resources\Halaqah\HalaqahResource;
use App\Filament\Resources\Imunisasi\ImunisasiResource;
use App\Filament\Resources\Inventaris\InventarisResource;
use App\Filament\Resources\IzinSantri\IzinSantriResource;
use App\Filament\Resources\Jadwal\JadwalResource;
use App\Filament\Resources\JadwalCbt\JadwalCbtResource;
use App\Filament\Resources\JadwalPiket\JadwalPiketResource;
use App\Filament\Resources\JamPelajaran\JamPelajaranResource;
use App\Filament\Resources\Jurnal\JurnalResource;
use App\Filament\Resources\JurnalMengajar\JurnalMengajarResource;
use App\Filament\Resources\KalenderAkademik\KalenderAkademikResource;
use App\Filament\Resources\Kamar\KamarResource;
use App\Filament\Resources\KartuRfid\KartuRfidResource;
use App\Filament\Resources\KasTransaksi\KasTransaksiResource;
use App\Filament\Resources\KasusBk\KasusBkResource;
use App\Filament\Resources\KategoriPoin\KategoriPoinResource;
use App\Filament\Resources\KbArtikel\KbArtikelResource;
use App\Filament\Resources\KejadianAsrama\KejadianAsramaResource;
use App\Filament\Resources\Kelas\KelasResource;
use App\Filament\Resources\KomponenNilai\KomponenNilaiResource;
use App\Filament\Resources\Konseling\KonselingResource;
use App\Filament\Resources\LaporanKeamanan\LaporanKeamananResource;
use App\Filament\Resources\LaporanKerusakan\LaporanKerusakanResource;
use App\Filament\Resources\LaporanPerundungan\LaporanPerundunganResource;
use App\Filament\Resources\LogSesiAgent\LogSesiAgentResource;
use App\Filament\Resources\Mapel\MapelResource;
use App\Filament\Resources\MasaKhidmat\MasaKhidmatResource;
use App\Filament\Resources\NotifikasiJenis\NotifikasiJenisResource;
use App\Filament\Resources\NotifikasiOutbox\NotifikasiOutboxResource;
use App\Filament\Resources\OpnameKas\OpnameKasResource;
use App\Filament\Resources\PaymentInvoice\PaymentInvoiceResource;
use App\Filament\Resources\Pegawai\PegawaiResource;
use App\Filament\Resources\Pelanggaran\PelanggaranResource;
use App\Filament\Resources\Pembayaran\PembayaranResource;
use App\Filament\Resources\PemeliharaanJadwal\PemeliharaanJadwalResource;
use App\Filament\Resources\Pengumuman\PengumumanResource;
use App\Filament\Resources\PenilaianKinerja\PenilaianKinerjaResource;
use App\Filament\Resources\Penjualan\PenjualanResource;
use App\Filament\Resources\PenugasanPengurus\PenugasanPengurusResource;
use App\Filament\Resources\PerangkatAbsen\PerangkatAbsenResource;
use App\Filament\Resources\PermintaanHapusData\PermintaanHapusDataResource;
use App\Filament\Resources\PerpustakaanBuku\PerpustakaanBukuResource;
use App\Filament\Resources\PerpustakaanPinjam\PerpustakaanPinjamResource;
use App\Filament\Resources\Persetujuan\PersetujuanResource;
use App\Filament\Resources\PesananBarang\PesananBarangResource;
use App\Filament\Resources\PesanLaporan\PesanLaporanResource;
use App\Filament\Resources\PinjamanPegawai\PinjamanPegawaiResource;
use App\Filament\Resources\PortofolioPegawai\PortofolioPegawaiResource;
use App\Filament\Resources\PrestasiSantri\PrestasiSantriResource;
use App\Filament\Resources\Produk\ProdukResource;
use App\Filament\Resources\Rapat\RapatResource;
use App\Filament\Resources\RekonsiliasiBank\RekonsiliasiBankResource;
use App\Filament\Resources\RencanaAjar\RencanaAjarResource;
use App\Filament\Resources\RewardPegawai\RewardPegawaiResource;
use App\Filament\Resources\RiwayatAiTutor\RiwayatAiTutorResource;
use App\Filament\Resources\RktProgram\RktProgramResource;
use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Resources\Ruang\RuangResource;
use App\Filament\Resources\Santri\SantriResource;
use App\Filament\Resources\SarprasPeminjaman\SarprasPeminjamanResource;
use App\Filament\Resources\ShiftKasir\ShiftKasirResource;
use App\Filament\Resources\ShuKoperasi\ShuKoperasiResource;
use App\Filament\Resources\Silabus\SilabusResource;
use App\Filament\Resources\Skl\SklResource;
use App\Filament\Resources\Soal\SoalResource;
use App\Filament\Resources\Sop\SopResource;
use App\Filament\Resources\SpmbGelombang\SpmbGelombangResource;
use App\Filament\Resources\SpmbJalur\SpmbJalurResource;
use App\Filament\Resources\SpmbPendaftar\SpmbPendaftarResource;
use App\Filament\Resources\SpmiSiklus\SpmiSiklusResource;
use App\Filament\Resources\StockOpname\StockOpnameResource;
use App\Filament\Resources\StrukturOrganisasi\StrukturOrganisasiResource;
use App\Filament\Resources\Supervisi\SupervisiResource;
use App\Filament\Resources\SupervisiInstrumen\SupervisiInstrumenResource;
use App\Filament\Resources\SuratKeluar\SuratKeluarResource;
use App\Filament\Resources\SuratMasuk\SuratMasukResource;
use App\Filament\Resources\SuratPanggilan\SuratPanggilanResource;
use App\Filament\Resources\SuratResmi\SuratResmiResource;
use App\Filament\Resources\SuratTemplate\SuratTemplateResource;
use App\Filament\Resources\Survei\SurveiResource;
use App\Filament\Resources\SurveiAman\SurveiAmanResource;
use App\Filament\Resources\TabunganMutasi\TabunganMutasiResource;
use App\Filament\Resources\Tagihan\TagihanResource;
use App\Filament\Resources\TagihanJenis\TagihanJenisResource;
use App\Filament\Resources\TahunAjaran\TahunAjaranResource;
use App\Filament\Resources\TargetTahfidz\TargetTahfidzResource;
use App\Filament\Resources\TasmiUjian\TasmiUjianResource;
use App\Filament\Resources\TempelRfid\TempelRfidResource;
use App\Filament\Resources\TesRiasec\TesRiasecResource;
use App\Filament\Resources\Tiket\TiketResource;
use App\Filament\Resources\TitipanMutasi\TitipanMutasiResource;
use App\Filament\Resources\TokenAgent\TokenAgentResource;
use App\Filament\Resources\TokenApi\TokenApiResource;
use App\Filament\Resources\TopupRequest\TopupRequestResource;
use App\Filament\Resources\Tugas\TugasResource;
use App\Filament\Resources\TugasTambahan\TugasTambahanResource;
use App\Filament\Resources\Ujian\UjianResource;
use App\Filament\Resources\UjianEvent\Pages\CetakEvent;
use App\Filament\Resources\UjianEvent\Pages\HariHEvent;
use App\Filament\Resources\UjianEvent\Pages\JadwalTulisEvent;
use App\Filament\Resources\UjianEvent\Pages\KursiEvent;
use App\Filament\Resources\UjianEvent\Pages\NaskahEvent;
use App\Filament\Resources\UjianEvent\Pages\NilaiEvent;
use App\Filament\Resources\UjianEvent\Pages\NilaiGabunganEvent;
use App\Filament\Resources\UjianEvent\Pages\PelaksanaanLisanEvent;
use App\Filament\Resources\UjianEvent\Pages\PengawasEvent;
use App\Filament\Resources\UjianEvent\Pages\PersiapanLisanEvent;
use App\Filament\Resources\UjianEvent\Pages\TugasHonorEvent;
use App\Filament\Resources\UjianEvent\UjianEventResource;
use App\Filament\Resources\UjianJenis\UjianJenisResource;
use App\Filament\Resources\UksKunjungan\UksKunjunganResource;
use App\Filament\Resources\UksPemeriksaan\UksPemeriksaanResource;
use App\Filament\Resources\Units\UnitResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Resources\Utang\UtangResource;
use App\Filament\Resources\Vendor\VendorResource;
use App\Filament\Resources\VerifikasiDokumen\VerifikasiDokumenResource;
use App\Filament\Resources\WaDevice\WaDeviceResource;
use App\Filament\Resources\Wali\WaliResource;
use App\Filament\Resources\WebhookKiriman\WebhookKirimanResource;
use App\Filament\Resources\WebhookLangganan\WebhookLanggananResource;
use App\Integrations\Ai\AiGateway;
use App\Models\TurProgres;
use App\Models\User;
use App\Support\Tur\RegistriTur;
use Filament\Pages\Page;
use Filament\Resources\Resource;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * Tombol "Panduan & Contoh" per halaman (SPEC §15A.6 butir 1).
 * Tombol hanya tampil bila halaman punya isi panduan — tidak ada panel kosong.
 * Isi panduan halaman lain menyusul di Fase 13 (dokumentasi pengguna).
 */
final class Panduan
{
    /** @var array<class-string, array{judul: string, view: string}> */
    private const PETA = [
        AbsenSaya::class => ['judul' => 'Absen Saya', 'view' => 'panduan.absen-saya'],
        AbsenKelas::class => ['judul' => 'Mengabsen kelas', 'view' => 'panduan.absen-kelas'],
        IzinSantriResource::class => ['judul' => 'Izin keluar/masuk', 'view' => 'panduan.izin-santri'],
        JurnalMengajarResource::class => ['judul' => 'Jurnal mengajar', 'view' => 'panduan.jurnal-mengajar'],
        IsiJurnal::class => ['judul' => 'Isi jurnal mengajar', 'view' => 'panduan.isi-jurnal'],
        CapaianKurikulum::class => ['judul' => 'Capaian kurikulum', 'view' => 'panduan.capaian-kurikulum'],
        SilabusTingkat::class => ['judul' => 'Silabus per tingkat', 'view' => 'panduan.silabus'],
        SilabusResource::class => ['judul' => 'Silabus per tingkat', 'view' => 'panduan.silabus'],
        RencanaAjarResource::class => ['judul' => "RPP & I'dad Tadris", 'view' => 'panduan.rencana-ajar'],
        AbsensiWajahResource::class => ['judul' => 'Antrean absen wajah & lokasi', 'view' => 'panduan.antrean-absen-lokasi'],
        PerangkatAbsenResource::class => ['judul' => 'Perangkat absen & kiosk', 'view' => 'panduan.perangkat-absen'],
        KartuRfidResource::class => ['judul' => 'Kartu RFID', 'view' => 'panduan.kartu-rfid'],
        PusatImpor::class => ['judul' => 'Pusat Impor Data', 'view' => 'panduan.pusat-impor'],
        InputNilai::class => ['judul' => 'Input nilai', 'view' => 'panduan.input-nilai'],
        SoalResource::class => ['judul' => 'Bank soal', 'view' => 'panduan.bank-soal'],
        UjianResource::class => ['judul' => 'Ujian & CBT', 'view' => 'panduan.ujian'],
        JadwalCbtResource::class => ['judul' => 'Jadwal CBT', 'view' => 'panduan.jadwal-cbt'],
        BankSoalResource::class => ['judul' => 'Bank soal CBT', 'view' => 'panduan.bank-cbt'],
        // Tahap 12C-2: sub-halaman event ujian tulis & lisan (cakupan halaman lebih dulu dari resource).
        JadwalTulisEvent::class => ['judul' => 'Ujian tulis', 'view' => 'panduan.ujian-tulis'],
        KursiEvent::class => ['judul' => 'Ujian tulis', 'view' => 'panduan.ujian-tulis'],
        PengawasEvent::class => ['judul' => 'Ujian tulis', 'view' => 'panduan.ujian-tulis'],
        NaskahEvent::class => ['judul' => 'Ujian tulis', 'view' => 'panduan.ujian-tulis'],
        HariHEvent::class => ['judul' => 'Ujian tulis', 'view' => 'panduan.ujian-tulis'],
        NilaiEvent::class => ['judul' => 'Ujian tulis', 'view' => 'panduan.ujian-tulis'],
        PersiapanLisanEvent::class => ['judul' => 'Ujian lisan', 'view' => 'panduan.ujian-lisan'],
        PelaksanaanLisanEvent::class => ['judul' => 'Ujian lisan', 'view' => 'panduan.ujian-lisan'],
        TugasHonorEvent::class => ['judul' => 'Tugas, honor & pusat cetak', 'view' => 'panduan.tugas-honor-ujian'],
        CetakEvent::class => ['judul' => 'Tugas, honor & pusat cetak', 'view' => 'panduan.tugas-honor-ujian'],
        NilaiGabunganEvent::class => ['judul' => 'Nilai gabungan', 'view' => 'panduan.nilai-gabungan'],
        NaskahSaya::class => ['judul' => 'Naskah saya', 'view' => 'panduan.naskah-saya'],
        UjianEventResource::class => ['judul' => 'Event ujian & kartu peserta', 'view' => 'panduan.event-ujian'],
        UjianJenisResource::class => ['judul' => 'Event ujian & kartu peserta', 'view' => 'panduan.event-ujian'],
        PengajuanIjazah::class => ['judul' => 'Pengajuan ijazah', 'view' => 'panduan.pengajuan-ijazah'],
        PengaturanIjazahPage::class => ['judul' => 'Pengajuan ijazah', 'view' => 'panduan.pengajuan-ijazah'],
        ArsipIjazahResource::class => ['judul' => 'Pengajuan ijazah', 'view' => 'panduan.pengajuan-ijazah'],
        TranskripNilai::class => ['judul' => 'Transkrip nilai', 'view' => 'panduan.transkrip-nilai'],
        RaporKelas::class => ['judul' => 'Rapor & legger', 'view' => 'panduan.rapor-kelas'],
        AnalitikHasilBelajar::class => ['judul' => 'Analitik hasil belajar & profil', 'view' => 'panduan.analitik-hasil-belajar'],
        GaleriPondokResource::class => ['judul' => 'Galeri Pondok (foto publik)', 'view' => 'panduan.galeri-pondok'],
        SpmbPendaftarResource::class => ['judul' => 'SPMB online', 'view' => 'panduan.spmb'],
        SpmbGelombangResource::class => ['judul' => 'SPMB online', 'view' => 'panduan.spmb'],
        SpmbJalurResource::class => ['judul' => 'SPMB online', 'view' => 'panduan.spmb'],
        SetoranHafalan::class => ['judul' => 'Setoran hafalan', 'view' => 'panduan.setoran-hafalan'],
        PresensiAsrama::class => ['judul' => 'Presensi asrama', 'view' => 'panduan.presensi-asrama'],
        PelanggaranResource::class => ['judul' => 'Pelanggaran & poin', 'view' => 'panduan.pelanggaran'],
        UksKunjunganResource::class => ['judul' => 'Kunjungan UKS', 'view' => 'panduan.uks-kunjungan'],
        PapanKendaliKeuangan::class => ['judul' => 'Papan Kendali Keuangan', 'view' => 'panduan.keuangan-papan-kendali'],
        TagihanResource::class => ['judul' => 'Tagihan & piutang', 'view' => 'panduan.keuangan-tagihan'],
        PembayaranResource::class => ['judul' => 'Pembayaran & kwitansi', 'view' => 'panduan.keuangan-pembayaran'],
        BuktiTransferResource::class => ['judul' => 'Verifikasi bukti transfer', 'view' => 'panduan.keuangan-bukti-transfer'],
        KasTransaksiResource::class => ['judul' => 'Kas & bank', 'view' => 'panduan.keuangan-kas'],
        LaporanKeuangan::class => ['judul' => 'Laporan keuangan ISAK 35', 'view' => 'panduan.keuangan-laporan'],
        TutupBuku::class => ['judul' => 'Tutup buku', 'view' => 'panduan.keuangan-tutup-buku'],
        GajiPeriodeResource::class => ['judul' => 'Penggajian & honor', 'view' => 'panduan.sdm-penggajian'],
        AsetTetapResource::class => ['judul' => 'Aset tetap & penyusutan', 'view' => 'panduan.keuangan-aset-tetap'],
        AnggaranResource::class => ['judul' => 'Anggaran RAPBS/RKAS', 'view' => 'panduan.keuangan-anggaran'],
        KasirKoperasi::class => ['judul' => 'Kasir koperasi', 'view' => 'panduan.keuangan-kasir'],
        ShiftKasirResource::class => ['judul' => 'Shift kasir', 'view' => 'panduan.koperasi-shift'],
        PesananBarangResource::class => ['judul' => 'Pesanan & penerimaan barang', 'view' => 'panduan.koperasi-pesanan'],
        StockOpnameResource::class => ['judul' => 'Stock opname', 'view' => 'panduan.koperasi-opname'],
        LaporanKoperasi::class => ['judul' => 'Laporan koperasi', 'view' => 'panduan.koperasi-laporan'],
        ShuKoperasiResource::class => ['judul' => 'SHU koperasi', 'view' => 'panduan.koperasi-shu'],
        RewardPegawaiResource::class => ['judul' => 'Reward pegawai', 'view' => 'panduan.sdm-reward'],
        SaldoSaya::class => ['judul' => 'Saldo saya', 'view' => 'panduan.saldo-saya'],
        TitipanMutasiResource::class => ['judul' => 'Titipan lebih bayar', 'view' => 'panduan.keuangan-titipan'],
        // Fase 8 — Komunikasi & Layanan
        HalamanPesan::class => ['judul' => 'Pesan & grup kelas', 'view' => 'panduan.layanan-pesan'],
        PengumumanResource::class => ['judul' => 'Pengumuman bersasaran', 'view' => 'panduan.layanan-pengumuman'],
        TiketResource::class => ['judul' => 'Pusat Bantuan & tiket', 'view' => 'panduan.layanan-tiket'],
        SuratKeluarResource::class => ['judul' => 'Surat keluar & verifikasi QR', 'view' => 'panduan.layanan-surat-keluar'],
        PerpustakaanPinjamResource::class => ['judul' => 'Sirkulasi & denda perpustakaan', 'view' => 'panduan.layanan-sirkulasi'],
        LaporanKerusakanResource::class => ['judul' => 'Laporan kerusakan via QR', 'view' => 'panduan.sarpras-kerusakan'],
        BelProfilResource::class => ['judul' => 'Bel digital', 'view' => 'panduan.sarpras-bel'],
        EvotingResource::class => ['judul' => 'E-voting rahasia', 'view' => 'panduan.layanan-evoting'],
        NotifikasiJenisResource::class => ['judul' => 'Pengaturan notifikasi', 'view' => 'panduan.sistem-notifikasi'],
        DasborAlumni::class => ['judul' => 'Alumni & tracer study', 'view' => 'panduan.layanan-alumni'],
        AlumniResource::class => ['judul' => 'Alumni & tracer study', 'view' => 'panduan.layanan-alumni'],
        // Fase 9 — Dasbor & Mutu
        Ringkasan::class => ['judul' => 'Ringkasan & lampu kerja', 'view' => 'panduan.dasbor-ringkasan'],
        RaporPondokPage::class => ['judul' => 'Rapor Pondok', 'view' => 'panduan.mutu-rapor-pondok'],
        SupervisiResource::class => ['judul' => 'Supervisi akademik', 'view' => 'panduan.kinerja-supervisi'],
        SopResource::class => ['judul' => 'SOP berversi', 'view' => 'panduan.mutu-sop'],
        BaganOrganisasi::class => ['judul' => 'Bagan organisasi', 'view' => 'panduan.organisasi-bagan'],
        AmanahSaya::class => ['judul' => 'Amanah & SOP saya', 'view' => 'panduan.organisasi-amanah'],
        StrukturOrganisasiResource::class => ['judul' => 'Jabatan & tupoksi', 'view' => 'panduan.organisasi-jabatan'],
        DivisiResource::class => ['judul' => 'Jabatan & tupoksi', 'view' => 'panduan.organisasi-jabatan'],
        PenugasanPengurusResource::class => ['judul' => 'Penugasan pengurus', 'view' => 'panduan.organisasi-penugasan'],
        MasaKhidmatResource::class => ['judul' => 'Penugasan pengurus', 'view' => 'panduan.organisasi-penugasan'],
        SuratResmiResource::class => ['judul' => 'Surat resmi', 'view' => 'panduan.surat-resmi'],
        KopSurat::class => ['judul' => 'Kop & nomor surat', 'view' => 'panduan.surat-kop'],
        SuratMasukResource::class => ['judul' => 'Surat masuk & disposisi', 'view' => 'panduan.surat-masuk'],
        SuratSaya::class => ['judul' => 'Surat & disposisi saya', 'view' => 'panduan.surat-saya'],
        DokumenResmiResource::class => ['judul' => 'Dokumen resmi & pencarian', 'view' => 'panduan.mutu-dokumen'],
        // Fase 11 — REST API & webhook
        TokenApiResource::class => ['judul' => 'Token API', 'view' => 'panduan.sistem-token-api'],
        WebhookLanggananResource::class => ['judul' => 'Webhook keluar', 'view' => 'panduan.sistem-webhook'],
        // Fase 12 — AI Agent & MCP
        TokenAgentResource::class => ['judul' => 'Token AI agent', 'view' => 'panduan.sistem-agent-token'],
        AntreanPersetujuanAgent::class => ['judul' => 'Antrean persetujuan agent', 'view' => 'panduan.sistem-agent-antrean'],
        PemakaianAi::class => ['judul' => 'Pemakaian & pengaturan AI', 'view' => 'panduan.sistem-ai-pemakaian'],
        // Tahap 12E-1 — Analisis Potensi
        DasborPotensi::class => ['judul' => 'Analisis Potensi', 'view' => 'panduan.analisis-potensi'],
        SesiPotensi::class => ['judul' => 'Analisis Potensi', 'view' => 'panduan.analisis-potensi'],
        HasilPotensi::class => ['judul' => 'Analisis Potensi', 'view' => 'panduan.analisis-potensi'],
        KelompokPotensi::class => ['judul' => 'Analisis Potensi', 'view' => 'panduan.analisis-potensi'],
        InstrumenPotensi::class => ['judul' => 'Analisis Potensi', 'view' => 'panduan.analisis-potensi'],
        // Tahap 12E-2 — persetujuan wali, IQ psikolog, dan profil terpadu
        PersetujuanPotensi::class => ['judul' => 'Persetujuan & Profil Potensi', 'view' => 'panduan.profil-potensi'],
        IqEksternal::class => ['judul' => 'Persetujuan & Profil Potensi', 'view' => 'panduan.profil-potensi'],
        ProfilTerpadu::class => ['judul' => 'Persetujuan & Profil Potensi', 'view' => 'panduan.profil-potensi'],
        // Tahap 12E-3 — Laporan Kepribadian
        LaporanKepribadian::class => ['judul' => 'Laporan Kepribadian', 'view' => 'panduan.laporan-kepribadian'],
        // Tahap 13C (D-248): satu view untuk sekelompok halaman; `ringkas` = kalimat khusus halaman ini.
        KelasKosongPengganti::class => ['judul' => 'Kelas kosong & pengganti', 'view' => 'panduan.kbm-pemantauan', 'ringkas' => 'Pantau sesi hari ini yang belum diabsen dan belum berjurnal, lalu tunjuk pengganti.'],
        JadwalPiketResource::class => ['judul' => 'Jadwal piket', 'view' => 'panduan.kbm-pemantauan', 'ringkas' => 'Atur petugas piket per hari dan unit beserta tugasnya.'],
        LaporanKehadiranPage::class => ['judul' => 'Laporan kehadiran', 'view' => 'panduan.kbm-pemantauan', 'ringkas' => 'Rekap kehadiran harian per kelas atau per {santri} dalam satu periode, dengan unduhan Excel dan PDF.'],
        RekapBolos::class => ['judul' => 'Rekap bolos', 'view' => 'panduan.kbm-pemantauan', 'ringkas' => 'Daftar {santri} dengan pola bolos dalam 30 hari terakhir.'],
        SantriResource::class => ['judul' => 'Data {santri}', 'view' => 'panduan.data-santri', 'ringkas' => 'Kelola biodata {santri}, cetak kartu dan buku induk, serta catat mutasi.'],
        WaliResource::class => ['judul' => 'Data {wali}', 'view' => 'panduan.data-santri', 'ringkas' => 'Kelola kontak {wali} dan hubungannya dengan {santri}.'],
        KelasResource::class => ['judul' => 'Kelas & rombel', 'view' => 'panduan.data-kelas-mapel', 'ringkas' => 'Atur kelas per tahun ajaran, anggota, wali kelas, dan pengampu mapelnya.'],
        MapelResource::class => ['judul' => 'Mata pelajaran', 'view' => 'panduan.data-kelas-mapel', 'ringkas' => 'Atur mata pelajaran, rumpun, KKM, dan integrasi nilai antarjalur.'],
        BidangStudiResource::class => ['judul' => 'Bidang studi & SKS', 'view' => 'panduan.data-kelas-mapel', 'ringkas' => 'Kelompokkan mapel ke bidang studi beserta total SKS TMI Biasa dan Intensif.'],
        JadwalResource::class => ['judul' => 'Jadwal pelajaran', 'view' => 'panduan.jadwal-kalender', 'ringkas' => 'Susun slot jadwal per kelas; bentrok pengampu, ruang, atau kelas ditolak.'],
        JadwalKelas::class => ['judul' => 'Jadwal per kelas', 'view' => 'panduan.jadwal-kalender', 'ringkas' => 'Lihat jadwal satu kelas dalam kisi mingguan, atau gabungan pondok dan formal.'],
        JamPelajaranResource::class => ['judul' => 'Jam pelajaran', 'view' => 'panduan.jadwal-kalender', 'ringkas' => 'Atur jam mulai, selesai, dan istirahat untuk tiap unit dan profil.'],
        KalenderAkademikResource::class => ['judul' => 'Kalender akademik', 'view' => 'panduan.jadwal-kalender', 'ringkas' => 'Catat libur, ujian, dan kegiatan yang menentukan hari efektif.'],
        TahunAjaranResource::class => ['judul' => 'Tahun ajaran & semester', 'view' => 'panduan.tahun-kenaikan', 'ringkas' => 'Buka atau tutup tahun ajaran dan ganti semester aktif per unit.'],
        KenaikanKelas::class => ['judul' => 'Kenaikan kelas', 'view' => 'panduan.tahun-kenaikan', 'ringkas' => 'Proses naik, tinggal, atau lulus untuk satu kelas sekaligus, dengan pratinjau.'],
        TugasResource::class => ['judul' => 'Tugas', 'view' => 'panduan.nilai-tugas', 'ringkas' => 'Buat tugas per kelas dan mapel, periksa pengumpulannya, lalu kirim nilainya ke lembar nilai.'],
        KomponenNilaiResource::class => ['judul' => 'Komponen nilai', 'view' => 'panduan.nilai-tugas', 'ringkas' => 'Atur komponen nilai dan bobotnya untuk setiap unit.'],
        KetuntasanRemedial::class => ['judul' => 'Ketuntasan & remedial', 'view' => 'panduan.nilai-tugas', 'ringkas' => 'Lihat {santri} yang belum mencapai KKM dan catat nilai remedialnya.'],
        SklResource::class => ['judul' => 'SKL & e-ijazah', 'view' => 'panduan.dokumen-qr', 'ringkas' => 'Terbitkan surat keterangan lulus ber-QR dari rapor final, atau cabut dengan alasan.'],
        VerifikasiDokumenResource::class => ['judul' => 'Verifikasi dokumen', 'view' => 'panduan.dokumen-qr', 'ringkas' => 'Daftar semua kode QR dokumen resmi, status berlakunya, dan pencabutannya.'],
        AnalitikAkademikPage::class => ['judul' => 'Analitik akademik', 'view' => 'panduan.analitik-akademik', 'ringkas' => 'Rata-rata, ketuntasan per kelas dan mapel, serta sebaran nilai semester aktif.'],
        RiwayatAiTutorResource::class => ['judul' => 'Riwayat AI Tutor', 'view' => 'panduan.riwayat-tutor', 'ringkas' => 'Tinjau percakapan {santri} dengan AI Tutor; setiap pembukaan dicatat.'],
        KamarResource::class => ['judul' => 'Kamar asrama', 'view' => 'panduan.asrama', 'ringkas' => 'Atur kamar, {musyrif}, dan penempatan {santri}.'],
        AsramaGedungResource::class => ['judul' => 'Gedung asrama', 'view' => 'panduan.asrama', 'ringkas' => 'Daftar gedung asrama putra dan putri.'],
        KejadianAsramaResource::class => ['judul' => 'Kejadian asrama', 'view' => 'panduan.asrama', 'ringkas' => 'Catat kejadian di asrama dan tindak lanjutnya; bila perlu teruskan ke Bimbingan Konseling.'],
        KedatanganSantriPage::class => ['judul' => 'Kedatangan {santri}', 'view' => 'panduan.asrama', 'ringkas' => 'Tandai {santri} yang sudah tiba setelah libur dan lihat yang terlambat.'],
        PersetujuanDataWali::class => ['judul' => 'Persetujuan data {wali}', 'view' => 'panduan.persetujuan-data', 'ringkas' => 'Catat izin {wali} atas data GPS dan wajah anak, lalu daftarkan atau hapus data wajahnya.'],
        PermintaanHapusDataResource::class => ['judul' => 'Permintaan hapus data', 'view' => 'panduan.persetujuan-data', 'ringkas' => 'Tangani permintaan hapus data yang masuk dari halaman publik.'],
        ProgresTahfidz::class => ['judul' => 'Progres tahfidz', 'view' => 'panduan.tahfidz-btq', 'ringkas' => 'Lihat capaian 30 juz setiap {santri} dibandingkan targetnya.'],
        HalaqahResource::class => ['judul' => 'Halaqah', 'view' => 'panduan.tahfidz-btq', 'ringkas' => 'Atur kelompok tahfidz atau BTQ, pembimbing, dan anggotanya.'],
        TargetTahfidzResource::class => ['judul' => 'Target hafalan', 'view' => 'panduan.tahfidz-btq', 'ringkas' => 'Tetapkan target juz untuk satu kelas atau satu {santri}.'],
        TasmiUjianResource::class => ['judul' => 'Ujian tasmi\'', 'view' => 'panduan.tahfidz-btq', 'ringkas' => 'Riwayat ujian tasmi\' per juz beserta nilai dan predikatnya.'],
        BtqLevelResource::class => ['judul' => 'Level BTQ', 'view' => 'panduan.tahfidz-btq', 'ringkas' => 'Atur jenjang baca tulis Al-Qur\'an dan kenaikan level {santri}.'],
        RekapDisiplin::class => ['judul' => 'Rekap disiplin', 'view' => 'panduan.bk-disiplin', 'ringkas' => 'Poin bersih setiap {santri}, jaraknya ke ambang berikutnya, dan tindakan yang menunggu.'],
        SuratPanggilanResource::class => ['judul' => 'Surat panggilan', 'view' => 'panduan.bk-disiplin', 'ringkas' => 'Terbitkan surat panggilan {wali}, tandai terkirim, dan catat hasil pertemuannya.'],
        KategoriPoinResource::class => ['judul' => 'Kategori poin', 'view' => 'panduan.bk-disiplin', 'ringkas' => 'Daftar pelanggaran dan prestasi beserta besar poinnya.'],
        AmbangPoinResource::class => ['judul' => 'Ambang poin', 'view' => 'panduan.bk-disiplin', 'ringkas' => 'Tentukan tindakan otomatis saat poin bersih mencapai batas tertentu.'],
        KasusBkResource::class => ['judul' => 'Kasus BK', 'view' => 'panduan.bk-konseling', 'ringkas' => 'Buka dan pantau kasus Bimbingan Konseling sampai selesai atau dirujuk.'],
        KonselingResource::class => ['judul' => 'Sesi konseling', 'view' => 'panduan.bk-konseling', 'ringkas' => 'Catat sesi konseling; isinya terenkripsi dan hanya dibuka konselor yang berizin.'],
        TesRiasecResource::class => ['judul' => 'Karier (RIASEC)', 'view' => 'panduan.bk-konseling', 'ringkas' => 'Tes minat 30 butir yang memberi kode minat dan saran jurusan.'],
        LaporanKeamananResource::class => ['judul' => 'Keamanan kelas', 'view' => 'panduan.rasa-aman', 'ringkas' => 'Laporkan {santri} yang tidak ada di kelas saat jam pelajaran dan tindak lanjutnya.'],
        LaporanPerundunganResource::class => ['judul' => 'Pondok Aman & Nyaman', 'view' => 'panduan.rasa-aman', 'ringkas' => 'Baca dan tanggapi laporan perundungan, termasuk yang anonim.'],
        SurveiAmanResource::class => ['judul' => 'Survei rasa aman', 'view' => 'panduan.rasa-aman', 'ringkas' => 'Buka survei anonim dan baca skor rasa aman {santri}.'],
        UksPemeriksaanResource::class => ['judul' => 'Pemeriksaan berkala', 'view' => 'panduan.uks-berkala', 'ringkas' => 'Catat tinggi, berat, gigi, dan mata {santri}; IMT dihitung otomatis.'],
        ImunisasiResource::class => ['judul' => 'Imunisasi', 'view' => 'panduan.uks-berkala', 'ringkas' => 'Catat imunisasi banyak {santri} dalam satu kegiatan.'],
        JurnalKebiasaan::class => ['judul' => 'Jurnal kebiasaan', 'view' => 'panduan.kesiswaan', 'ringkas' => 'Centang 7 Kebiasaan Anak Indonesia Hebat setiap hari per kelas atau kamar.'],
        EkskulResource::class => ['judul' => 'Ekstrakurikuler', 'view' => 'panduan.kesiswaan', 'ringkas' => 'Atur ekskul, anggota, presensi, dan nilai semesternya.'],
        PrestasiSantriResource::class => ['judul' => 'Prestasi & talenta', 'view' => 'panduan.kesiswaan', 'ringkas' => 'Catat prestasi {santri}; yang berkategori poin mengurangi poin pelanggaran.'],
        PersetujuanResource::class => ['judul' => 'Persetujuan keuangan', 'view' => 'panduan.keuangan-persetujuan', 'ringkas' => 'Setujui atau tolak transaksi besar, pembatalan, dan tutup buku.'],
        TagihanJenisResource::class => ['judul' => 'Jenis tagihan', 'view' => 'panduan.saldo-santri', 'ringkas' => 'Atur nominal, akun, dana, dan jatuh tempo setiap jenis tagihan.'],
        PaymentInvoiceResource::class => ['judul' => 'Pembayaran daring', 'view' => 'panduan.saldo-santri', 'ringkas' => 'Buat invoice VA, QRIS, atau tautan bayar dan pantau statusnya.'],
        TabunganMutasiResource::class => ['judul' => 'Tabungan {santri}', 'view' => 'panduan.saldo-santri', 'ringkas' => 'Catat setor dan tarik tabungan dengan saldo berjalan.'],
        TopupRequestResource::class => ['judul' => 'Top-up saldo', 'view' => 'panduan.saldo-santri', 'ringkas' => 'Verifikasi top-up saldo koperasi dari {wali} atau catat top-up di loket.'],
        PenjualanResource::class => ['judul' => 'Transaksi koperasi', 'view' => 'panduan.koperasi-produk', 'ringkas' => 'Riwayat penjualan per outlet, cetak struk, dan ajukan pembatalan.'],
        ProdukResource::class => ['judul' => 'Produk & outlet', 'view' => 'panduan.koperasi-produk', 'ringkas' => 'Atur outlet, produk, harga jual, stok, dan label barcode.'],
        OpnameKasResource::class => ['judul' => 'Opname kas', 'view' => 'panduan.kas-rekonsiliasi', 'ringkas' => 'Hitung uang tunai per pecahan dan bandingkan dengan saldo buku.'],
        RekonsiliasiBankResource::class => ['judul' => 'Rekonsiliasi bank', 'view' => 'panduan.kas-rekonsiliasi', 'ringkas' => 'Cocokkan saldo rekening koran dengan saldo buku setiap bulan.'],
        BukuKasUmum::class => ['judul' => 'Buku kas umum', 'view' => 'panduan.kas-rekonsiliasi', 'ringkas' => 'Lihat mutasi satu akun kas atau bank dengan saldo berjalan.'],
        UtangResource::class => ['judul' => 'Utang usaha', 'view' => 'panduan.utang-donasi', 'ringkas' => 'Catat faktur vendor dan bayar bertahap; PPh 23 jasa dipotong otomatis.'],
        VendorResource::class => ['judul' => 'Vendor', 'view' => 'panduan.utang-donasi', 'ringkas' => 'Daftar pemasok beserta kontak dan NPWP-nya.'],
        DonasiResource::class => ['judul' => 'Donasi & infak', 'view' => 'panduan.utang-donasi', 'ringkas' => 'Catat donasi, kelola kampanye, dan cetak kwitansi donatur.'],
        JurnalResource::class => ['judul' => 'Jurnal', 'view' => 'panduan.akuntansi', 'ringkas' => 'Baca buku jurnal dan buat jurnal umum bila diperlukan.'],
        BosRealisasiResource::class => ['judul' => 'Dana BOS', 'view' => 'panduan.akuntansi', 'ringkas' => 'Catat belanja Dana BOS terhadap baris RKAS yang sudah disahkan.'],
        BuktiPotongResource::class => ['judul' => 'Pusat pajak', 'view' => 'panduan.akuntansi', 'ringkas' => 'Lihat bukti potong PPh 21 dan PPh 23, lalu catat setorannya per masa.'],
        AkunResource::class => ['judul' => 'Bagan akun', 'view' => 'panduan.akuntansi', 'ringkas' => 'Atur daftar akun ISAK 35 dan saldo awalnya.'],
        AbsenWajahSaya::class => ['judul' => 'Absen masuk & pulang', 'view' => 'panduan.absensi-pegawai', 'ringkas' => 'Absen masuk dan pulang dari HP dengan wajah dan lokasi.'],
        PegawaiResource::class => ['judul' => '{Ustadz} & tendik', 'view' => 'panduan.data-pegawai', 'ringkas' => 'Kelola data pegawai sekaligus akun masuknya.'],
        AbsensiPegawaiPage::class => ['judul' => 'Absensi pegawai', 'view' => 'panduan.absensi-pegawai', 'ringkas' => 'Isi absensi pegawai per tanggal dan lihat rekap bulan berjalan.'],
        TugasTambahanResource::class => ['judul' => 'Tugas tambahan', 'view' => 'panduan.data-pegawai', 'ringkas' => 'Catat tugas tambahan pegawai beserta SK, masa tugas, dan jam ekuivalen.'],
        PortofolioPegawaiResource::class => ['judul' => 'Portofolio pegawai', 'view' => 'panduan.data-pegawai', 'ringkas' => 'Simpan pelatihan, karya, sertifikat, dan prestasi pegawai.'],
        AdministrasiUstadzResource::class => ['judul' => 'Checklist administrasi', 'view' => 'panduan.data-pegawai', 'ringkas' => 'Kirim dan periksa kelengkapan perangkat ajar {ustadz} per semester.'],
        TempelRfidResource::class => ['judul' => 'Riwayat tempel kartu', 'view' => 'panduan.absensi-pegawai', 'ringkas' => 'Lihat riwayat tempel kartu RFID dan hasil bacanya.'],
        GajiKomponenResource::class => ['judul' => 'Komponen gaji & honor', 'view' => 'panduan.gaji-cuti', 'ringkas' => 'Atur komponen gaji, tarif honor per jam, dan gaji tiap pegawai.'],
        CutiPengajuanResource::class => ['judul' => 'Cuti pegawai', 'view' => 'panduan.gaji-cuti', 'ringkas' => 'Ajukan cuti, lalu pejabat lain menyetujui atau menolaknya.'],
        PinjamanPegawaiResource::class => ['judul' => 'Pinjaman pegawai', 'view' => 'panduan.gaji-cuti', 'ringkas' => 'Cairkan pinjaman pegawai dan pantau angsurannya.'],
        SupervisiInstrumenResource::class => ['judul' => 'Instrumen supervisi', 'view' => 'panduan.supervisi-penilaian', 'ringkas' => 'Susun butir pengamatan dan bobot untuk supervisi.'],
        RaporKinerja::class => ['judul' => 'Rapor kinerja {ustadz}', 'view' => 'panduan.supervisi-penilaian', 'ringkas' => 'Skor kinerja {ustadz} yang dihitung otomatis dari data harian.'],
        PenilaianKinerjaResource::class => ['judul' => 'PKG / PKKS', 'view' => 'panduan.supervisi-penilaian', 'ringkas' => 'Isi penilaian kinerja guru atau kepala sekolah per tahun.'],
        EvaluasiMudirPage::class => ['judul' => 'Evaluasi {mudir}', 'view' => 'panduan.mutu-siklus', 'ringkas' => 'Kepatuhan {ustadz}, antrean pekerjaan lembaga, dan tren skor Rapor Pondok.'],
        KesiapanData::class => ['judul' => 'Kesiapan data', 'view' => 'panduan.mutu-siklus', 'ringkas' => 'Periksa bidang Rapor Pondok yang datanya belum cukup dan buka menu pengisiannya.'],
        RktProgramResource::class => ['judul' => 'Rencana kerja tahunan', 'view' => 'panduan.mutu-siklus', 'ringkas' => 'Catat program kerja, anggaran, realisasi, dan progresnya.'],
        SpmiSiklusResource::class => ['judul' => 'Siklus mutu (SPMI)', 'view' => 'panduan.mutu-siklus', 'ringkas' => 'Jalankan siklus mutu dari penetapan standar sampai peningkatan.'],
        AkreditasiButirResource::class => ['judul' => 'Akreditasi', 'view' => 'panduan.mutu-siklus', 'ringkas' => 'Isi skor penilaian mandiri dan bukti untuk setiap butir akreditasi.'],
        SuratTemplateResource::class => ['judul' => 'Templat surat', 'view' => 'panduan.surat-rapat', 'ringkas' => 'Susun isi baku surat dengan penanda yang diisi otomatis.'],
        RapatResource::class => ['judul' => 'Rapat', 'view' => 'panduan.surat-rapat', 'ringkas' => 'Jadwalkan rapat, kirim undangan, dan simpan notulennya.'],
        RuangResource::class => ['judul' => 'Ruang', 'view' => 'panduan.sarpras', 'ringkas' => 'Daftar ruang dan label QR untuk melaporkan kerusakan.'],
        InventarisResource::class => ['judul' => 'Inventaris', 'view' => 'panduan.sarpras', 'ringkas' => 'Catat barang per ruang, jumlah, dan kondisinya.'],
        SarprasPeminjamanResource::class => ['judul' => 'Peminjaman sarpras', 'view' => 'panduan.sarpras', 'ringkas' => 'Ajukan dan proses peminjaman ruang atau barang.'],
        PemeliharaanJadwalResource::class => ['judul' => 'Pemeliharaan', 'view' => 'panduan.sarpras', 'ringkas' => 'Jadwalkan perawatan berkala dan catat pelaksanaannya.'],
        PerpustakaanBukuResource::class => ['judul' => 'Katalog perpustakaan', 'view' => 'panduan.layanan-sirkulasi', 'ringkas' => 'Kelola buku, eksemplar ber-barcode, dan buku digital. Tambah buku lebih dulu, lalu <strong>Tambah eksemplar</strong>.'],
        BelSuaraResource::class => ['judul' => 'Suara bel', 'view' => 'panduan.sarpras-bel', 'ringkas' => 'Kelola rekaman atau teks yang dibacakan sebagai suara bel.'],
        KbArtikelResource::class => ['judul' => 'Basis pengetahuan', 'view' => 'panduan.layanan-umum', 'ringkas' => 'Tulis artikel yang menjadi sumber jawaban AI Pusat Bantuan.'],
        SurveiResource::class => ['judul' => 'Survei', 'view' => 'panduan.layanan-umum', 'ringkas' => 'Buat survei, pilih respondennya, dan baca rekap jawabannya.'],
        BukuTamuResource::class => ['judul' => 'Buku tamu', 'view' => 'panduan.layanan-umum', 'ringkas' => 'Catat tamu yang datang dan jam keluarnya.'],
        AlumniInfoResource::class => ['judul' => 'Info alumni', 'view' => 'panduan.layanan-alumni', 'ringkas' => 'Terbitkan info lowongan, beasiswa, dan kegiatan untuk alumni.'],
        LogSesiAgentResource::class => ['judul' => 'Log sesi agent', 'view' => 'panduan.sistem-agent-antrean', 'ringkas' => 'Riwayat setiap tool yang dipanggil AI agent: waktu, risiko, hasil, dan durasinya. Hanya untuk dibaca.'],
        PengaturanPondok::class => ['judul' => 'Pengaturan pondok', 'view' => 'panduan.pengaturan-lembaga', 'ringkas' => 'Atur identitas, kontak, rekening, dan istilah yang dipakai di seluruh aplikasi.'],
        UnitResource::class => ['judul' => 'Unit pendidikan', 'view' => 'panduan.pengaturan-lembaga', 'ringkas' => 'Atur unit, jenjang, NPSN, dan kepala unitnya.'],
        ModulAktif::class => ['judul' => 'Modul aktif', 'view' => 'panduan.pengaturan-lembaga', 'ringkas' => 'Nyalakan atau matikan modul pilihan.'],
        UserResource::class => ['judul' => 'Pengguna & akun', 'view' => 'panduan.akun-keamanan', 'ringkas' => 'Buat akun, atur peran dan unit, reset kata sandi, atau nonaktifkan akun.'],
        RoleResource::class => ['judul' => 'Peran & izin', 'view' => 'panduan.akun-keamanan', 'ringkas' => 'Tentukan izin yang dimiliki setiap peran.'],
        AuditLogResource::class => ['judul' => 'Riwayat aktivitas', 'view' => 'panduan.akun-keamanan', 'ringkas' => 'Telusuri siapa mengubah apa dan kapan. Hanya untuk dibaca.'],
        WaDeviceResource::class => ['judul' => 'Perangkat WhatsApp', 'view' => 'panduan.sistem-notifikasi', 'ringkas' => 'Atur nomor pengirim untuk OTP dan broadcast beserta cadangannya.'],
        NotifikasiOutboxResource::class => ['judul' => 'Log notifikasi', 'view' => 'panduan.sistem-notifikasi', 'ringkas' => 'Lihat status setiap notifikasi, alasan gagalnya, dan kirim ulang.'],
        PesanLaporanResource::class => ['judul' => 'Moderasi pesan', 'view' => 'panduan.layanan-pesan', 'ringkas' => 'Tinjau pesan yang dilaporkan, lalu sembunyikan atau abaikan laporannya.'],
        WebhookKirimanResource::class => ['judul' => 'Log webhook', 'view' => 'panduan.sistem-webhook', 'ringkas' => 'Lihat hasil setiap kiriman webhook dan kirim ulang yang gagal.'],
        BeritaResource::class => ['judul' => 'Berita publik', 'view' => 'panduan.berita-publik', 'ringkas' => 'Tulis dan terbitkan berita di website pondok.'],
    ];

    /**
     * @param  array<string>  $scopes  render-hook scopes halaman (kelas Page, dan kelas Resource bila ada)
     * @return array{judul: string, view: string, ringkas: string|null}|null
     */
    public static function untuk(array $scopes): ?array
    {
        foreach ($scopes as $scope) {
            if (isset(self::PETA[$scope]) && view()->exists(self::PETA[$scope]['view'])) {
                $p = self::PETA[$scope];
                $istilah = fn (string $teks): string => strtr($teks, self::penandaIstilah());

                return ['judul' => Str::ucfirst($istilah($p['judul'])), 'view' => $p['view'], 'ringkas' => isset($p['ringkas']) ? $istilah($p['ringkas']) : null];
            }
        }

        return null;
    }

    /** @return array<string, string> penanda `{santri}` / `{Santri}` di PETA → istilah dari Pengaturan */
    private static function penandaIstilah(): array
    {
        $hasil = [];

        foreach (['santri', 'ustadz', 'wali', 'mudir', 'musyrif'] as $k) {
            $hasil['{'.$k.'}'] = mb_strtolower(istilah($k));
            $hasil['{'.ucfirst($k).'}'] = istilah($k);
        }

        return $hasil;
    }

    /**
     * Tombol "?" kepala halaman (HP). Tampil di semua halaman sejak Fase 12: slide-over selalu punya tab Pemandu AI & Tur.
     *
     * @param  array<string>  $scopes
     */
    public static function tombol(array $scopes): string
    {
        if (! auth()->user() instanceof User) {
            return '';
        }

        /** @var View $view */
        $view = view('filament.panduan.tombol', ['judul' => self::untuk($scopes)['judul'] ?? self::judulHalaman($scopes)]);

        return $view->render();
    }

    /**
     * Slide-over bertab + data tur (BODY_END, D-129/D-130). Tab Panduan hanya bila halaman punya konten.
     *
     * @param  array<string>  $scopes
     */
    public static function lembar(array $scopes): string
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return '';
        }

        $panduan = self::untuk($scopes);
        $halaman = self::judulHalaman($scopes);
        $tur = RegistriTur::untuk($user, 'admin');

        /** @var View $view */
        $view = view('filament.panduan.lembar', [
            'panduan' => $panduan,
            'judul' => $panduan['judul'] ?? $halaman,
            'konteks' => Crypt::encryptString($halaman),
            'urlPemandu' => route('filament.admin.pemandu'),
            'pemanduAktif' => app(AiGateway::class)->fiturAktif('pemandu'),
            'saran' => self::saran($user),
            'tur' => $tur,
            'progres' => TurProgres::query()->where('user_id', $user->id)->whereIn('skenario', array_keys($tur))->pluck('status', 'skenario')->all(),
        ]);

        return $view->render().RegistriTur::skrip($user, 'admin');
    }

    /** @param  array<string>  $scopes */
    private static function judulHalaman(array $scopes): string
    {
        foreach ($scopes as $scope) {
            if (is_subclass_of($scope, Page::class) || is_subclass_of($scope, Resource::class)) {
                return (string) $scope::getNavigationLabel();
            }
        }

        return 'Halaman ini';
    }

    /** @return list<string> contoh pertanyaan sesuai izin */
    private static function saran(User $user): array
    {
        return array_values(array_filter([
            $user->can('absensi.catat_sesi') ? 'Di mana saya mengabsen kelas?' : null,
            $user->can('tagihan.view') ? 'Bagaimana melihat tunggakan per kelas?' : null,
            $user->can('agent.setujui') ? 'Di mana menyetujui tindakan AI agent?' : null,
            'Bagaimana mengganti kata sandi saya?',
        ]));
    }
}
