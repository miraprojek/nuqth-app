<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Jenis dokumen ber-QR verifikasi (Tahap 12D-1, D-164). Prefiks kode: R., ASTS., KHS., ANL., PRF., T., IJZ., KM., EQ., SQ., PP., KPR., SHF., PO., SO., SHU., SK., SPA., STG., SKT. */
enum JenisDokumenVerifikasi: string implements HasLabel
{
    case RaporPondok = 'rapor_pondok';
    case RaporFormal = 'rapor_formal';
    case Asts = 'asts';
    case Khs = 'khs';
    case Analitik = 'analitik';
    case Profil = 'profil';
    case Transkrip = 'transkrip';
    case Ijazah = 'ijazah';
    case PotensiKm = 'potensi_km';
    case PotensiEq = 'potensi_eq';
    case PotensiSq = 'potensi_sq';
    case ProfilPotensi = 'profil_potensi';
    case LaporanKepribadian = 'laporan_kepribadian';
    case LaporanShift = 'laporan_shift';
    case PoKoperasi = 'po_koperasi';
    case BaOpname = 'ba_opname';
    case ShuKoperasi = 'shu_koperasi';
    case SkPengurus = 'sk_pengurus';
    case Spa = 'spa';
    case SuratTugas = 'surat_tugas';
    case SuratKeterangan = 'surat_keterangan';

    public function getLabel(): string
    {
        return match ($this) {
            self::RaporPondok => 'Rapor Pondok TMI',
            self::RaporFormal => 'Rapor Kurikulum Merdeka',
            self::Asts => 'Laporan ASTS',
            self::Khs => 'Kartu Hasil Studi (KHS)',
            self::Analitik => 'Laporan Analitik Hasil Belajar',
            self::Profil => 'Profil Perkembangan Santri',
            self::Transkrip => 'Transkrip Nilai',
            self::Ijazah => 'Ijazah',
            self::PotensiKm => 'Laporan Kecerdasan Majemuk',
            self::PotensiEq => 'Laporan Kecerdasan Emosional',
            self::PotensiSq => 'Laporan Kecerdasan Spiritual',
            self::ProfilPotensi => 'Profil Potensi Santri',
            self::LaporanKepribadian => 'Laporan Kepribadian Santri',
            self::LaporanShift => 'Laporan Shift dan Setoran Kasir',
            self::PoKoperasi => 'Purchase Order Koperasi',
            self::BaOpname => 'Berita Acara Stock Opname',
            self::ShuKoperasi => 'Penetapan SHU Koperasi',
            self::SkPengurus => 'Surat Keputusan Pengangkatan Pengurus',
            self::Spa => 'Surat Pengangkatan dan Pemberian Amanah',
            self::SuratTugas => 'Surat Tugas',
            self::SuratKeterangan => 'Surat Keterangan',
        };
    }

    public function prefiks(): string
    {
        return match ($this) {
            self::RaporPondok, self::RaporFormal => 'R',
            self::Asts => 'ASTS',
            self::Khs => 'KHS',
            self::Analitik => 'ANL',
            self::Profil => 'PRF',
            self::Transkrip => 'T',
            self::Ijazah => 'IJZ',
            self::PotensiKm => 'KM',
            self::PotensiEq => 'EQ',
            self::PotensiSq => 'SQ',
            self::ProfilPotensi => 'PP',
            self::LaporanKepribadian => 'KPR',
            self::LaporanShift => 'SHF',
            self::PoKoperasi => 'PO',
            self::BaOpname => 'SO',
            self::ShuKoperasi => 'SHU',
            self::SkPengurus => 'SK',
            self::Spa => 'SPA',
            self::SuratTugas => 'STG',
            self::SuratKeterangan => 'SKT',
        };
    }

    /** Izin yang dibutuhkan untuk menerbitkan kode jenis ini. */
    public function izinTerbit(): string
    {
        return match ($this) {
            self::Analitik, self::Profil => 'analitik.cetak',
            self::Transkrip => 'transkrip.cetak',
            self::Ijazah => 'ijazah.setujui',
            self::PotensiKm, self::PotensiEq, self::PotensiSq => 'potensi.cetak',
            self::ProfilPotensi => 'potensi_bk.profil_setujui',
            self::LaporanKepribadian => 'kepribadian.cetak',
            self::LaporanShift => 'koperasi.shift_verifikasi',
            self::PoKoperasi => 'koperasi.po_setujui',
            self::BaOpname => 'koperasi.opname_sahkan',
            self::ShuKoperasi => 'koperasi.shu_sahkan',
            self::SkPengurus, self::Spa, self::SuratTugas, self::SuratKeterangan => 'surat_resmi.sahkan',
            default => 'rapor.cetak',
        };
    }
}
