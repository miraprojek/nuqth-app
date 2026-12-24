<?php

namespace App\Accounting;

use App\Enums\TipeAkun;

/**
 * Template bagan akun bawaan entitas nonlaba berorientasi ISAK 35 (SPEC §7.6, §18).
 * Kode 1 digit = header kelompok, 2 digit = header subkelompok, 4 digit = akun posting.
 * `sistem` menandai akun yang dipakai posting rules (PetaAkun).
 */
final class CoaBawaan
{
    /**
     * @return list<array{kode: string, nama: string, tipe: TipeAkun, induk: string|null, header?: bool, normal?: string, kas?: string, arus?: string, sistem?: string}>
     */
    public static function daftar(): array
    {
        $aset = TipeAkun::Aset;
        $liab = TipeAkun::Liabilitas;
        $pend = TipeAkun::Pendapatan;
        $beban = TipeAkun::Beban;

        return [
            ['kode' => '1', 'nama' => 'ASET', 'tipe' => $aset, 'induk' => null, 'header' => true],
            ['kode' => '11', 'nama' => 'Aset Lancar', 'tipe' => $aset, 'induk' => '1', 'header' => true],
            ['kode' => '1101', 'nama' => 'Kas Tunai Bendahara', 'tipe' => $aset, 'induk' => '11', 'kas' => 'tunai', 'sistem' => PetaAkun::KAS_TUNAI],
            ['kode' => '1102', 'nama' => 'Kas Kecil', 'tipe' => $aset, 'induk' => '11', 'kas' => 'tunai'],
            ['kode' => '1111', 'nama' => 'Bank Utama (Rekening Operasional)', 'tipe' => $aset, 'induk' => '11', 'kas' => 'bank', 'sistem' => PetaAkun::BANK_UTAMA],
            ['kode' => '1112', 'nama' => 'Bank Lain', 'tipe' => $aset, 'induk' => '11', 'kas' => 'bank'],
            ['kode' => '1113', 'nama' => 'Rekening Penampung Pembayaran Daring', 'tipe' => $aset, 'induk' => '11', 'kas' => 'bank', 'sistem' => PetaAkun::KAS_GATEWAY],
            ['kode' => '1201', 'nama' => 'Piutang Santri', 'tipe' => $aset, 'induk' => '11', 'sistem' => PetaAkun::PIUTANG_SANTRI],
            ['kode' => '1202', 'nama' => 'Piutang Lain-lain', 'tipe' => $aset, 'induk' => '11'],
            ['kode' => '1203', 'nama' => 'Piutang Pinjaman Pegawai', 'tipe' => $aset, 'induk' => '11', 'sistem' => PetaAkun::PIUTANG_PEGAWAI],
            ['kode' => '1301', 'nama' => 'Persediaan', 'tipe' => $aset, 'induk' => '11', 'sistem' => PetaAkun::PERSEDIAAN],
            ['kode' => '1401', 'nama' => 'Uang Muka & Biaya Dibayar di Muka', 'tipe' => $aset, 'induk' => '11'],
            ['kode' => '12', 'nama' => 'Aset Tidak Lancar', 'tipe' => $aset, 'induk' => '1', 'header' => true],
            ['kode' => '1501', 'nama' => 'Tanah', 'tipe' => $aset, 'induk' => '12', 'arus' => 'investasi'],
            ['kode' => '1502', 'nama' => 'Bangunan', 'tipe' => $aset, 'induk' => '12', 'arus' => 'investasi'],
            ['kode' => '1503', 'nama' => 'Kendaraan', 'tipe' => $aset, 'induk' => '12', 'arus' => 'investasi'],
            ['kode' => '1504', 'nama' => 'Peralatan & Inventaris', 'tipe' => $aset, 'induk' => '12', 'arus' => 'investasi'],
            ['kode' => '1509', 'nama' => 'Akumulasi Penyusutan', 'tipe' => $aset, 'induk' => '12', 'normal' => 'kredit', 'arus' => 'investasi', 'sistem' => PetaAkun::AKUMULASI_PENYUSUTAN],

            ['kode' => '2', 'nama' => 'LIABILITAS', 'tipe' => $liab, 'induk' => null, 'header' => true],
            ['kode' => '21', 'nama' => 'Liabilitas Jangka Pendek', 'tipe' => $liab, 'induk' => '2', 'header' => true],
            ['kode' => '2101', 'nama' => 'Utang Usaha', 'tipe' => $liab, 'induk' => '21', 'sistem' => PetaAkun::UTANG_USAHA],
            ['kode' => '2102', 'nama' => 'Utang Gaji & Honor', 'tipe' => $liab, 'induk' => '21', 'sistem' => PetaAkun::UTANG_GAJI],
            ['kode' => '2103', 'nama' => 'Pendapatan Diterima di Muka', 'tipe' => $liab, 'induk' => '21'],
            ['kode' => '2104', 'nama' => 'Titipan Santri (Lebih Bayar)', 'tipe' => $liab, 'induk' => '21', 'sistem' => PetaAkun::TITIPAN_SANTRI],
            ['kode' => '2105', 'nama' => 'Utang Pajak (PPh 21/23)', 'tipe' => $liab, 'induk' => '21', 'sistem' => PetaAkun::UTANG_PAJAK],
            ['kode' => '2106', 'nama' => 'Utang Tabungan Santri', 'tipe' => $liab, 'induk' => '21', 'sistem' => PetaAkun::UTANG_TABUNGAN],
            ['kode' => '2107', 'nama' => 'Utang Saldo Koperasi Santri', 'tipe' => $liab, 'induk' => '21', 'sistem' => PetaAkun::UTANG_SALDO_SANTRI],
            ['kode' => '2108', 'nama' => 'Utang Saldo Pegawai', 'tipe' => $liab, 'induk' => '21', 'sistem' => PetaAkun::UTANG_SALDO_PEGAWAI],
            ['kode' => '22', 'nama' => 'Liabilitas Jangka Panjang', 'tipe' => $liab, 'induk' => '2', 'header' => true],
            ['kode' => '2201', 'nama' => 'Utang Jangka Panjang', 'tipe' => $liab, 'induk' => '22', 'arus' => 'pendanaan'],

            ['kode' => '3', 'nama' => 'ASET NETO', 'tipe' => TipeAkun::AsetNetoTanpaPembatasan, 'induk' => null, 'header' => true],
            ['kode' => '3101', 'nama' => 'Aset Neto Tanpa Pembatasan', 'tipe' => TipeAkun::AsetNetoTanpaPembatasan, 'induk' => '3', 'sistem' => PetaAkun::ASET_NETO_TANPA],
            ['kode' => '3102', 'nama' => 'Aset Neto Ditetapkan: Cadangan Usaha Koperasi', 'tipe' => TipeAkun::AsetNetoTanpaPembatasan, 'induk' => '3', 'sistem' => PetaAkun::SHU_CADANGAN],
            ['kode' => '3103', 'nama' => 'Aset Neto Ditetapkan: Pengembangan Pondok', 'tipe' => TipeAkun::AsetNetoTanpaPembatasan, 'induk' => '3', 'sistem' => PetaAkun::SHU_PENGEMBANGAN],
            ['kode' => '3104', 'nama' => 'Aset Neto Ditetapkan: Insentif Asatidz & Pegawai', 'tipe' => TipeAkun::AsetNetoTanpaPembatasan, 'induk' => '3', 'sistem' => PetaAkun::SHU_INSENTIF],
            ['kode' => '3105', 'nama' => 'Aset Neto Ditetapkan: Dana Sosial Santri', 'tipe' => TipeAkun::AsetNetoTanpaPembatasan, 'induk' => '3', 'sistem' => PetaAkun::SHU_SOSIAL],
            ['kode' => '3201', 'nama' => 'Aset Neto Dengan Pembatasan', 'tipe' => TipeAkun::AsetNetoDenganPembatasan, 'induk' => '3', 'sistem' => PetaAkun::ASET_NETO_DENGAN],

            ['kode' => '4', 'nama' => 'PENDAPATAN', 'tipe' => $pend, 'induk' => null, 'header' => true],
            ['kode' => '41', 'nama' => 'Pendapatan Layanan Pendidikan', 'tipe' => $pend, 'induk' => '4', 'header' => true],
            ['kode' => '4101', 'nama' => 'Pendapatan SPP/Syahriah', 'tipe' => $pend, 'induk' => '41'],
            ['kode' => '4102', 'nama' => 'Pendapatan Uang Makan', 'tipe' => $pend, 'induk' => '41'],
            ['kode' => '4103', 'nama' => 'Pendapatan Asrama', 'tipe' => $pend, 'induk' => '41'],
            ['kode' => '4104', 'nama' => 'Pendapatan Daftar Ulang', 'tipe' => $pend, 'induk' => '41'],
            ['kode' => '4105', 'nama' => 'Pendapatan Kitab & Seragam', 'tipe' => $pend, 'induk' => '41'],
            ['kode' => '4106', 'nama' => 'Pendapatan Kegiatan', 'tipe' => $pend, 'induk' => '41'],
            ['kode' => '4190', 'nama' => 'Potongan Pendapatan (Diskon)', 'tipe' => $pend, 'induk' => '41', 'normal' => 'debit', 'sistem' => PetaAkun::POTONGAN_PENDAPATAN],
            ['kode' => '42', 'nama' => 'Sumbangan & Hibah', 'tipe' => $pend, 'induk' => '4', 'header' => true],
            ['kode' => '4201', 'nama' => 'Sumbangan Tidak Terikat', 'tipe' => $pend, 'induk' => '42', 'sistem' => PetaAkun::SUMBANGAN_TANPA],
            ['kode' => '4202', 'nama' => 'Sumbangan Terikat (Wakaf/Program)', 'tipe' => $pend, 'induk' => '42', 'sistem' => PetaAkun::SUMBANGAN_DENGAN],
            ['kode' => '4203', 'nama' => 'Dana BOS/Hibah Pemerintah', 'tipe' => $pend, 'induk' => '42', 'sistem' => PetaAkun::PENDAPATAN_BOS],
            ['kode' => '43', 'nama' => 'Pendapatan Lain', 'tipe' => $pend, 'induk' => '4', 'header' => true],
            ['kode' => '4301', 'nama' => 'Pendapatan Jasa Giro/Bagi Hasil', 'tipe' => $pend, 'induk' => '43', 'sistem' => PetaAkun::PENDAPATAN_JASA_GIRO],
            ['kode' => '4302', 'nama' => 'Pendapatan Lain-lain', 'tipe' => $pend, 'induk' => '43', 'sistem' => PetaAkun::PENDAPATAN_LAIN],
            ['kode' => '4303', 'nama' => 'Pendapatan Usaha Koperasi & Laundry', 'tipe' => $pend, 'induk' => '43', 'sistem' => PetaAkun::PENDAPATAN_KOPERASI],

            ['kode' => '5', 'nama' => 'BEBAN', 'tipe' => $beban, 'induk' => null, 'header' => true],
            ['kode' => '51', 'nama' => 'Beban Program Pendidikan & Pengasuhan', 'tipe' => $beban, 'induk' => '5', 'header' => true],
            ['kode' => '5101', 'nama' => 'Beban Gaji & Honor Pengajar', 'tipe' => $beban, 'induk' => '51', 'sistem' => PetaAkun::BEBAN_GAJI_PENGAJAR],
            ['kode' => '5102', 'nama' => 'Beban Konsumsi Santri', 'tipe' => $beban, 'induk' => '51'],
            ['kode' => '5103', 'nama' => 'Beban Kegiatan Santri', 'tipe' => $beban, 'induk' => '51'],
            ['kode' => '5104', 'nama' => 'Beban Kitab & Bahan Ajar', 'tipe' => $beban, 'induk' => '51'],
            ['kode' => '5105', 'nama' => 'Beban Beasiswa', 'tipe' => $beban, 'induk' => '51', 'sistem' => PetaAkun::BEBAN_BEASISWA],
            ['kode' => '5106', 'nama' => 'Beban Subsidi Santri', 'tipe' => $beban, 'induk' => '51', 'sistem' => PetaAkun::BEBAN_SUBSIDI],
            ['kode' => '5107', 'nama' => 'Beban Reward Kinerja Asatidz & Ustadzah', 'tipe' => $beban, 'induk' => '51', 'sistem' => PetaAkun::BEBAN_REWARD],
            ['kode' => '52', 'nama' => 'Beban Umum & Administrasi', 'tipe' => $beban, 'induk' => '5', 'header' => true],
            ['kode' => '5201', 'nama' => 'Beban Gaji Tenaga Kependidikan', 'tipe' => $beban, 'induk' => '52', 'sistem' => PetaAkun::BEBAN_GAJI_TENDIK],
            ['kode' => '5202', 'nama' => 'Beban Listrik, Air & Internet', 'tipe' => $beban, 'induk' => '52'],
            ['kode' => '5203', 'nama' => 'Beban Pemeliharaan', 'tipe' => $beban, 'induk' => '52'],
            ['kode' => '5204', 'nama' => 'Beban ATK & Administrasi', 'tipe' => $beban, 'induk' => '52'],
            ['kode' => '5205', 'nama' => 'Beban Administrasi Bank', 'tipe' => $beban, 'induk' => '52', 'sistem' => PetaAkun::BEBAN_ADMIN_BANK],
            ['kode' => '5206', 'nama' => 'Beban Selisih Kas', 'tipe' => $beban, 'induk' => '52', 'sistem' => PetaAkun::BEBAN_SELISIH_KAS],
            ['kode' => '5207', 'nama' => 'Beban Penyusutan', 'tipe' => $beban, 'induk' => '52', 'sistem' => PetaAkun::BEBAN_PENYUSUTAN],
            ['kode' => '5208', 'nama' => 'Harga Pokok Penjualan Koperasi', 'tipe' => $beban, 'induk' => '52', 'sistem' => PetaAkun::HPP_KOPERASI],
            ['kode' => '5209', 'nama' => 'Beban Selisih Persediaan', 'tipe' => $beban, 'induk' => '52', 'sistem' => PetaAkun::BEBAN_SELISIH_PERSEDIAAN],
            ['kode' => '5210', 'nama' => 'Beban Operasional Koperasi & Laundry', 'tipe' => $beban, 'induk' => '52', 'sistem' => PetaAkun::BEBAN_OPERASIONAL_KOPERASI],
            ['kode' => '5299', 'nama' => 'Beban Lain-lain', 'tipe' => $beban, 'induk' => '52'],
        ];
    }
}
