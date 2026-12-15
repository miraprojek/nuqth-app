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
        };
    }
}
