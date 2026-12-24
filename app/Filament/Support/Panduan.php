<?php

namespace App\Filament\Support;

use App\Filament\Pages\AbsenKelas;
use App\Filament\Pages\AbsenSaya;
use App\Filament\Pages\Agent\AntreanPersetujuanAgent;
use App\Filament\Pages\Agent\PemakaianAi;
use App\Filament\Pages\AnalitikHasilBelajar;
use App\Filament\Pages\CapaianKurikulum;
use App\Filament\Pages\DasborAlumni;
use App\Filament\Pages\InputNilai;
use App\Filament\Pages\IsiJurnal;
use App\Filament\Pages\Keuangan\KasirKoperasi;
use App\Filament\Pages\Keuangan\LaporanKeuangan;
use App\Filament\Pages\Keuangan\LaporanKoperasi;
use App\Filament\Pages\Keuangan\PapanKendaliKeuangan;
use App\Filament\Pages\Keuangan\TutupBuku;
use App\Filament\Pages\Mutu\RaporPondokPage;
use App\Filament\Pages\NaskahSaya;
use App\Filament\Pages\Organisasi\AmanahSaya;
use App\Filament\Pages\Organisasi\BaganOrganisasi;
use App\Filament\Pages\Pembinaan\DasborPotensi;
use App\Filament\Pages\Pembinaan\HasilPotensi;
use App\Filament\Pages\Pembinaan\InstrumenPotensi;
use App\Filament\Pages\Pembinaan\IqEksternal;
use App\Filament\Pages\Pembinaan\KelompokPotensi;
use App\Filament\Pages\Pembinaan\LaporanKepribadian;
use App\Filament\Pages\Pembinaan\PersetujuanPotensi;
use App\Filament\Pages\Pembinaan\PresensiAsrama;
use App\Filament\Pages\Pembinaan\ProfilTerpadu;
use App\Filament\Pages\Pembinaan\SesiPotensi;
use App\Filament\Pages\Pembinaan\SetoranHafalan;
use App\Filament\Pages\PengajuanIjazah;
use App\Filament\Pages\PengaturanIjazahPage;
use App\Filament\Pages\Pesan as HalamanPesan;
use App\Filament\Pages\PusatImpor;
use App\Filament\Pages\RaporKelas;
use App\Filament\Pages\Ringkasan;
use App\Filament\Pages\SaldoSaya;
use App\Filament\Pages\SilabusTingkat;
use App\Filament\Pages\Surat\KopSurat;
use App\Filament\Pages\Surat\SuratSaya;
use App\Filament\Pages\TranskripNilai;
use App\Filament\Resources\AbsensiWajah\AbsensiWajahResource;
use App\Filament\Resources\Alumni\AlumniResource;
use App\Filament\Resources\Anggaran\AnggaranResource;
use App\Filament\Resources\ArsipIjazah\ArsipIjazahResource;
use App\Filament\Resources\AsetTetap\AsetTetapResource;
use App\Filament\Resources\BankSoal\BankSoalResource;
use App\Filament\Resources\BelProfil\BelProfilResource;
use App\Filament\Resources\BuktiTransfer\BuktiTransferResource;
use App\Filament\Resources\Divisi\DivisiResource;
use App\Filament\Resources\DokumenResmi\DokumenResmiResource;
use App\Filament\Resources\Evoting\EvotingResource;
use App\Filament\Resources\GajiPeriode\GajiPeriodeResource;
use App\Filament\Resources\GaleriPondok\GaleriPondokResource;
use App\Filament\Resources\IzinSantri\IzinSantriResource;
use App\Filament\Resources\JadwalCbt\JadwalCbtResource;
use App\Filament\Resources\JurnalMengajar\JurnalMengajarResource;
use App\Filament\Resources\KartuRfid\KartuRfidResource;
use App\Filament\Resources\KasTransaksi\KasTransaksiResource;
use App\Filament\Resources\LaporanKerusakan\LaporanKerusakanResource;
use App\Filament\Resources\MasaKhidmat\MasaKhidmatResource;
use App\Filament\Resources\NotifikasiJenis\NotifikasiJenisResource;
use App\Filament\Resources\Pelanggaran\PelanggaranResource;
use App\Filament\Resources\Pembayaran\PembayaranResource;
use App\Filament\Resources\Pengumuman\PengumumanResource;
use App\Filament\Resources\PenugasanPengurus\PenugasanPengurusResource;
use App\Filament\Resources\PerangkatAbsen\PerangkatAbsenResource;
use App\Filament\Resources\PerpustakaanPinjam\PerpustakaanPinjamResource;
use App\Filament\Resources\PesananBarang\PesananBarangResource;
use App\Filament\Resources\RencanaAjar\RencanaAjarResource;
use App\Filament\Resources\RewardPegawai\RewardPegawaiResource;
use App\Filament\Resources\ShiftKasir\ShiftKasirResource;
use App\Filament\Resources\ShuKoperasi\ShuKoperasiResource;
use App\Filament\Resources\Silabus\SilabusResource;
use App\Filament\Resources\Soal\SoalResource;
use App\Filament\Resources\Sop\SopResource;
use App\Filament\Resources\SpmbGelombang\SpmbGelombangResource;
use App\Filament\Resources\SpmbJalur\SpmbJalurResource;
use App\Filament\Resources\SpmbPendaftar\SpmbPendaftarResource;
use App\Filament\Resources\StockOpname\StockOpnameResource;
use App\Filament\Resources\StrukturOrganisasi\StrukturOrganisasiResource;
use App\Filament\Resources\Supervisi\SupervisiResource;
use App\Filament\Resources\SuratKeluar\SuratKeluarResource;
use App\Filament\Resources\SuratMasuk\SuratMasukResource;
use App\Filament\Resources\SuratResmi\SuratResmiResource;
use App\Filament\Resources\Tagihan\TagihanResource;
use App\Filament\Resources\Tiket\TiketResource;
use App\Filament\Resources\TitipanMutasi\TitipanMutasiResource;
use App\Filament\Resources\TokenAgent\TokenAgentResource;
use App\Filament\Resources\TokenApi\TokenApiResource;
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
use App\Filament\Resources\WebhookLangganan\WebhookLanggananResource;
use App\Integrations\Ai\AiGateway;
use App\Models\TurProgres;
use App\Models\User;
use App\Support\Tur\RegistriTur;
use Filament\Pages\Page;
use Filament\Resources\Resource;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Crypt;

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
    ];

    /**
     * @param  array<string>  $scopes  render-hook scopes halaman (kelas Page, dan kelas Resource bila ada)
     * @return array{judul: string, view: string}|null
     */
    public static function untuk(array $scopes): ?array
    {
        foreach ($scopes as $scope) {
            if (isset(self::PETA[$scope]) && view()->exists(self::PETA[$scope]['view'])) {
                return self::PETA[$scope];
            }
        }

        return null;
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
