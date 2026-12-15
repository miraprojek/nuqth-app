<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Asal jurnal (SPEC §7.6) + awalan nomornya. */
enum SumberJurnal: string implements HasLabel
{
    case Tagihan = 'tagihan';
    case Pembayaran = 'pembayaran';
    case Potongan = 'potongan';
    case Kas = 'kas';
    case Manual = 'manual';
    case SaldoAwal = 'saldo_awal';
    case Opname = 'opname';
    case Rekonsiliasi = 'rekonsiliasi';
    case Pembatalan = 'pembatalan';
    case Penutupan = 'penutupan';
    // Fase 7
    case Titipan = 'titipan';
    case Gaji = 'gaji';
    case Utang = 'utang';
    case Pinjaman = 'pinjaman';
    case Aset = 'aset';
    case Penyusutan = 'penyusutan';
    case Bos = 'bos';
    case Pajak = 'pajak';
    case Tabungan = 'tabungan';
    case Donasi = 'donasi';
    case Koperasi = 'koperasi';

    public function getLabel(): string
    {
        return match ($this) {
            self::Tagihan => 'Tagihan terbit',
            self::Pembayaran => 'Pembayaran',
            self::Potongan => 'Diskon/beasiswa',
            self::Kas => 'Kas & bank',
            self::Manual => 'Jurnal umum',
            self::SaldoAwal => 'Saldo awal',
            self::Opname => 'Selisih opname kas',
            self::Rekonsiliasi => 'Penyesuaian rekonsiliasi',
            self::Pembatalan => 'Pembalik (void)',
            self::Penutupan => 'Penutupan tahun buku',
            self::Titipan => 'Titipan santri',
            self::Gaji => 'Gaji & honor',
            self::Utang => 'Utang usaha',
            self::Pinjaman => 'Pinjaman pegawai',
            self::Aset => 'Aset tetap',
            self::Penyusutan => 'Penyusutan aset',
            self::Bos => 'Realisasi Dana BOS',
            self::Pajak => 'Setoran pajak',
            self::Tabungan => 'Tabungan santri',
            self::Donasi => 'Donasi & infak',
            self::Koperasi => 'Koperasi & laundry',
        };
    }

    public function awalan(): string
    {
        return match ($this) {
            self::Tagihan => 'TGH',
            self::Pembayaran => 'BYR',
            self::Potongan => 'PTG',
            self::Kas => 'KAS',
            self::Manual => 'JU',
            self::SaldoAwal => 'SA',
            self::Opname => 'OPN',
            self::Rekonsiliasi => 'REK',
            self::Pembatalan => 'BTL',
            self::Penutupan => 'TTP',
            self::Titipan => 'TIT',
            self::Gaji => 'GJ',
            self::Utang => 'UTG',
            self::Pinjaman => 'PJM',
            self::Aset => 'AST',
            self::Penyusutan => 'SST',
            self::Bos => 'BOS',
            self::Pajak => 'PJK',
            self::Tabungan => 'TAB',
            self::Donasi => 'DON',
            self::Koperasi => 'KOP',
        };
    }
}
