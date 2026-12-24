<?php

namespace App\Filament\Support;

use App\Filament\Pages\AbsenSaya;
use App\Filament\Pages\AbsensiPegawaiPage;
use App\Filament\Pages\AbsenWajahSaya;
use App\Filament\Pages\Agent\AntreanPersetujuanAgent;
use App\Filament\Pages\Agent\PemakaianAi;
use App\Filament\Pages\AnalitikHasilBelajar;
use App\Filament\Pages\CapaianKurikulum;
use App\Filament\Pages\DasborAlumni;
use App\Filament\Pages\InputNilai;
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
use App\Filament\Pages\Pesan;
use App\Filament\Pages\PusatImpor;
use App\Filament\Pages\RaporKelas;
use App\Filament\Pages\RekapBolos;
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
use App\Filament\Resources\UjianEvent\UjianEventResource;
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
use Filament\Pages\Page;
use Filament\Resources\Resource as ResourcePanel;

/**
 * Sub-kelompok menu tiap pilar (D-230), berurutan seperti tampil di panel menu. Peta ini SATU-SATUNYA tempat menentukan
 * kelompok dan urutan menu; resource/page baru wajib didaftarkan di sini (dijaga MenuPanelTest). Pilarnya harus sama
 * dengan $navigationGroup kelas itu.
 */
enum SubNavigasi
{
    case KehadiranKbm;
    case DataMaster;
    case KurikulumAjar;
    case UjianCbt;
    case PenilaianIjazah;
    case AnalitikBelajar;
    case Spmb;
    case Asrama;
    case Tahfidz;
    case BkDisiplin;
    case RasaAman;
    case Uks;
    case Kesiswaan;
    case Potensi;
    case KendaliPersetujuan;
    case TagihanSaldo;
    case Koperasi;
    case KasAset;
    case Akuntansi;
    case RuangKerja;
    case Kepegawaian;
    case GajiCutiReward;
    case SupervisiKinerja;
    case MutuSpmi;
    case Organisasi;
    case Persuratan;
    case SarprasPustaka;
    case KomunikasiLayanan;
    case Alumni;
    case AiAgent;
    case Lembaga;
    case AkunKeamanan;
    case NotifikasiWa;
    case IntegrasiApi;
    case WebsitePublik;

    public function pilar(): GrupNavigasi
    {
        return match ($this) {
            self::KehadiranKbm,
            self::DataMaster,
            self::KurikulumAjar,
            self::UjianCbt,
            self::PenilaianIjazah,
            self::AnalitikBelajar,
            self::Spmb => GrupNavigasi::Akademik,
            self::Asrama,
            self::Tahfidz,
            self::BkDisiplin,
            self::RasaAman,
            self::Uks,
            self::Kesiswaan,
            self::Potensi => GrupNavigasi::Pembinaan,
            self::KendaliPersetujuan,
            self::TagihanSaldo,
            self::Koperasi,
            self::KasAset,
            self::Akuntansi => GrupNavigasi::Keuangan,
            self::RuangKerja,
            self::Kepegawaian,
            self::GajiCutiReward,
            self::SupervisiKinerja,
            self::MutuSpmi,
            self::Organisasi,
            self::Persuratan,
            self::SarprasPustaka,
            self::KomunikasiLayanan,
            self::Alumni => GrupNavigasi::Sdm,
            self::AiAgent,
            self::Lembaga,
            self::AkunKeamanan,
            self::NotifikasiWa,
            self::IntegrasiApi,
            self::WebsitePublik => GrupNavigasi::Sistem,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::KehadiranKbm => 'Kehadiran & KBM',
            self::DataMaster => 'Data Master & Jadwal',
            self::KurikulumAjar => 'Kurikulum & Perangkat Ajar',
            self::UjianCbt => 'Ujian & CBT',
            self::PenilaianIjazah => 'Penilaian, Rapor & Ijazah',
            self::AnalitikBelajar => 'Analitik & AI Belajar',
            self::Spmb => 'Penerimaan '.istilah('santri').' (SPMB)',
            self::Asrama => 'Asrama & Kepengasuhan',
            self::Tahfidz => 'Tahfidz & BTQ',
            self::BkDisiplin => 'BK & Kedisiplinan',
            self::RasaAman => 'Keamanan & Rasa Aman',
            self::Uks => 'Kesehatan (UKS)',
            self::Kesiswaan => 'Kesiswaan, Ekskul & Prestasi',
            self::Potensi => 'Potensi & Kepribadian',
            self::KendaliPersetujuan => 'Kendali & Persetujuan',
            self::TagihanSaldo => 'Tagihan & Saldo '.istilah('santri'),
            self::Koperasi => 'Koperasi & POS',
            self::KasAset => 'Kas, Bank & Aset/Utang',
            self::Akuntansi => 'Akuntansi, Anggaran & Tutup Buku',
            self::RuangKerja => 'Ruang Kerja Saya',
            self::Kepegawaian => 'Kepegawaian & Absensi',
            self::GajiCutiReward => 'Gaji, Cuti & Reward',
            self::SupervisiKinerja => 'Supervisi & Kinerja',
            self::MutuSpmi => 'Mutu & Akreditasi (SPMI)',
            self::Organisasi => 'Organisasi & SOP',
            self::Persuratan => 'Persuratan & Rapat',
            self::SarprasPustaka => 'Sarpras & Perpustakaan',
            self::KomunikasiLayanan => 'Komunikasi & Layanan Umum',
            self::Alumni => 'Alumni',
            self::AiAgent => 'AI Agent',
            self::Lembaga => 'Pengaturan Lembaga',
            self::AkunKeamanan => 'Akun & Keamanan',
            self::NotifikasiWa => 'Notifikasi & WhatsApp',
            self::IntegrasiApi => 'Integrasi API',
            self::WebsitePublik => 'Website Publik',
        };
    }

    /** @return list<class-string<Page>|class-string<ResourcePanel>> */
    public function kelas(): array
    {
        return match ($this) {
            self::KehadiranKbm => [
                AbsenSaya::class,
                JurnalMengajarResource::class,
                KelasKosongPengganti::class,
                JadwalPiketResource::class,
                LaporanKehadiranPage::class,
                RekapBolos::class,
            ],
            self::DataMaster => [
                SantriResource::class,
                WaliResource::class,
                KelasResource::class,
                MapelResource::class,
                BidangStudiResource::class,
                JadwalResource::class,
                JadwalKelas::class,
                JamPelajaranResource::class,
                KalenderAkademikResource::class,
                TahunAjaranResource::class,
                KenaikanKelas::class,
                PusatImpor::class,
            ],
            self::KurikulumAjar => [
                SilabusTingkat::class,
                SilabusResource::class,
                RencanaAjarResource::class,
                CapaianKurikulum::class,
            ],
            self::UjianCbt => [
                UjianEventResource::class,
                NaskahSaya::class,
                BankSoalResource::class,
                JadwalCbtResource::class,
                UjianResource::class,
                SoalResource::class,
            ],
            self::PenilaianIjazah => [
                TugasResource::class,
                InputNilai::class,
                KomponenNilaiResource::class,
                KetuntasanRemedial::class,
                RaporKelas::class,
                TranskripNilai::class,
                SklResource::class,
                PengajuanIjazah::class,
                ArsipIjazahResource::class,
                PengaturanIjazahPage::class,
            ],
            self::AnalitikBelajar => [
                AnalitikHasilBelajar::class,
                AnalitikAkademikPage::class,
                RiwayatAiTutorResource::class,
            ],
            self::Spmb => [
                SpmbPendaftarResource::class,
                SpmbGelombangResource::class,
                SpmbJalurResource::class,
            ],
            self::Asrama => [
                KamarResource::class,
                PresensiAsrama::class,
                KejadianAsramaResource::class,
                AsramaGedungResource::class,
                IzinSantriResource::class,
                KedatanganSantriPage::class,
                PersetujuanDataWali::class,
            ],
            self::Tahfidz => [
                ProgresTahfidz::class,
                SetoranHafalan::class,
                HalaqahResource::class,
                TargetTahfidzResource::class,
                TasmiUjianResource::class,
                BtqLevelResource::class,
            ],
            self::BkDisiplin => [
                RekapDisiplin::class,
                PelanggaranResource::class,
                SuratPanggilanResource::class,
                KasusBkResource::class,
                KonselingResource::class,
                TesRiasecResource::class,
                KategoriPoinResource::class,
                AmbangPoinResource::class,
            ],
            self::RasaAman => [
                LaporanKeamananResource::class,
                LaporanPerundunganResource::class,
                SurveiAmanResource::class,
            ],
            self::Uks => [
                UksKunjunganResource::class,
                UksPemeriksaanResource::class,
                ImunisasiResource::class,
            ],
            self::Kesiswaan => [
                JurnalKebiasaan::class,
                EkskulResource::class,
                PrestasiSantriResource::class,
            ],
            self::Potensi => [
                DasborPotensi::class,
                SesiPotensi::class,
                HasilPotensi::class,
                ProfilTerpadu::class,
                KelompokPotensi::class,
                IqEksternal::class,
                PersetujuanPotensi::class,
                InstrumenPotensi::class,
                LaporanKepribadian::class,
            ],
            self::KendaliPersetujuan => [
                PapanKendaliKeuangan::class,
                PersetujuanResource::class,
            ],
            self::TagihanSaldo => [
                TagihanResource::class,
                TagihanJenisResource::class,
                PembayaranResource::class,
                BuktiTransferResource::class,
                PaymentInvoiceResource::class,
                TitipanMutasiResource::class,
                TabunganMutasiResource::class,
                TopupRequestResource::class,
            ],
            self::Koperasi => [
                KasirKoperasi::class,
                PenjualanResource::class,
                ShiftKasirResource::class,
                ProdukResource::class,
                PesananBarangResource::class,
                StockOpnameResource::class,
                LaporanKoperasi::class,
                ShuKoperasiResource::class,
            ],
            self::KasAset => [
                KasTransaksiResource::class,
                OpnameKasResource::class,
                RekonsiliasiBankResource::class,
                BukuKasUmum::class,
                UtangResource::class,
                VendorResource::class,
                AsetTetapResource::class,
                DonasiResource::class,
            ],
            self::Akuntansi => [
                JurnalResource::class,
                LaporanKeuangan::class,
                AnggaranResource::class,
                BosRealisasiResource::class,
                BuktiPotongResource::class,
                TutupBuku::class,
                AkunResource::class,
            ],
            self::RuangKerja => [
                AbsenWajahSaya::class,
                AmanahSaya::class,
                SuratSaya::class,
                SaldoSaya::class,
            ],
            self::Kepegawaian => [
                PegawaiResource::class,
                AbsensiPegawaiPage::class,
                AbsensiWajahResource::class,
                TugasTambahanResource::class,
                PortofolioPegawaiResource::class,
                AdministrasiUstadzResource::class,
                PerangkatAbsenResource::class,
                KartuRfidResource::class,
                TempelRfidResource::class,
            ],
            self::GajiCutiReward => [
                GajiPeriodeResource::class,
                GajiKomponenResource::class,
                CutiPengajuanResource::class,
                PinjamanPegawaiResource::class,
                RewardPegawaiResource::class,
            ],
            self::SupervisiKinerja => [
                SupervisiResource::class,
                SupervisiInstrumenResource::class,
                RaporKinerja::class,
                PenilaianKinerjaResource::class,
            ],
            self::MutuSpmi => [
                RaporPondokPage::class,
                EvaluasiMudirPage::class,
                KesiapanData::class,
                RktProgramResource::class,
                SpmiSiklusResource::class,
                AkreditasiButirResource::class,
                DokumenResmiResource::class,
            ],
            self::Organisasi => [
                BaganOrganisasi::class,
                PenugasanPengurusResource::class,
                StrukturOrganisasiResource::class,
                DivisiResource::class,
                MasaKhidmatResource::class,
                SopResource::class,
            ],
            self::Persuratan => [
                SuratResmiResource::class,
                SuratMasukResource::class,
                SuratKeluarResource::class,
                SuratTemplateResource::class,
                KopSurat::class,
                RapatResource::class,
            ],
            self::SarprasPustaka => [
                RuangResource::class,
                InventarisResource::class,
                SarprasPeminjamanResource::class,
                LaporanKerusakanResource::class,
                PemeliharaanJadwalResource::class,
                PerpustakaanBukuResource::class,
                PerpustakaanPinjamResource::class,
                BelProfilResource::class,
                BelSuaraResource::class,
            ],
            self::KomunikasiLayanan => [
                Pesan::class,
                PengumumanResource::class,
                TiketResource::class,
                KbArtikelResource::class,
                SurveiResource::class,
                EvotingResource::class,
                BukuTamuResource::class,
            ],
            self::Alumni => [
                AlumniResource::class,
                DasborAlumni::class,
                AlumniInfoResource::class,
            ],
            self::AiAgent => [
                AntreanPersetujuanAgent::class,
                TokenAgentResource::class,
                LogSesiAgentResource::class,
                PemakaianAi::class,
            ],
            self::Lembaga => [
                PengaturanPondok::class,
                UnitResource::class,
                ModulAktif::class,
            ],
            self::AkunKeamanan => [
                UserResource::class,
                RoleResource::class,
                AuditLogResource::class,
                VerifikasiDokumenResource::class,
                PermintaanHapusDataResource::class,
            ],
            self::NotifikasiWa => [
                NotifikasiJenisResource::class,
                WaDeviceResource::class,
                NotifikasiOutboxResource::class,
                PesanLaporanResource::class,
            ],
            self::IntegrasiApi => [
                TokenApiResource::class,
                WebhookLanggananResource::class,
                WebhookKirimanResource::class,
            ],
            self::WebsitePublik => [
                BeritaResource::class,
                GaleriPondokResource::class,
            ],
        };
    }
}
