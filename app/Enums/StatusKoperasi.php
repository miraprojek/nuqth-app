<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Status shift kasir, pesanan barang (PO), dan stock opname koperasi (Tahap 12F-1). Warna selalu bersama ikon + teks. */
enum StatusKoperasi: string implements HasColor, HasIcon, HasLabel
{
    // Shift kasir
    case Buka = 'buka';
    case Tutup = 'tutup';
    case Diverifikasi = 'diverifikasi';
    // Pesanan barang
    case Draf = 'draf';
    case Menunggu = 'menunggu';
    case Dipesan = 'dipesan';
    case Sebagian = 'sebagian';
    case Diterima = 'diterima';
    case Ditutup = 'ditutup';
    // Stock opname
    case Hitung = 'hitung';
    case Diajukan = 'diajukan';
    case Disahkan = 'disahkan';
    case Batal = 'batal';

    public function getLabel(): string
    {
        return match ($this) {
            self::Buka => 'Terbuka',
            self::Tutup => 'Menunggu verifikasi',
            self::Diverifikasi => 'Diverifikasi',
            self::Draf => 'Draf',
            self::Menunggu => 'Menunggu persetujuan',
            self::Dipesan => 'Dipesan',
            self::Sebagian => 'Diterima sebagian',
            self::Diterima => 'Diterima lengkap',
            self::Ditutup => 'Sisa ditutup',
            self::Hitung => 'Sedang dihitung',
            self::Diajukan => 'Menunggu pengesahan',
            self::Disahkan => 'Disahkan',
            self::Batal => 'Dibatalkan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Diverifikasi, self::Diterima, self::Disahkan, self::Buka => 'success',
            self::Tutup, self::Menunggu, self::Dipesan, self::Sebagian, self::Hitung, self::Diajukan => 'warning',
            self::Draf, self::Ditutup, self::Batal => 'gray',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this->getColor()) {
            'success' => Heroicon::OutlinedCheckCircle,
            'warning' => Heroicon::OutlinedClock,
            default => Heroicon::OutlinedMinusCircle,
        };
    }
}
