<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/**
 * Status dokumen keuangan lanjutan (Fase 7): satu enum untuk semua siklus (draf → persetujuan → posting → lunas/batal)
 * agar label, warna, dan ikon seragam. Warna selalu disertai ikon + teks (SPEC §15A.3 ramah buta warna).
 */
enum StatusDokumen: string implements HasColor, HasIcon, HasLabel
{
    case Baru = 'baru';
    case Draf = 'draf';
    case Diajukan = 'diajukan';
    case Menunggu = 'menunggu';
    case MenungguPersetujuan = 'menunggu_persetujuan';
    case Aktif = 'aktif';
    case Belum = 'belum';
    case Sebagian = 'sebagian';
    case Lunas = 'lunas';
    case Diposting = 'diposting';
    case Dibayar = 'dibayar';
    case Diterima = 'diterima';
    case Diverifikasi = 'diverifikasi';
    case Disetujui = 'disetujui';
    case Disahkan = 'disahkan';
    case Selesai = 'selesai';
    case Terutang = 'terutang';
    case Disetor = 'disetor';
    case Kedaluwarsa = 'kedaluwarsa';
    case Gagal = 'gagal';
    case Ditolak = 'ditolak';
    case Dibatalkan = 'dibatalkan';
    case Batal = 'batal';
    case Dilepas = 'dilepas';
    case Tutup = 'tutup';

    public function getLabel(): string
    {
        return match ($this) {
            self::Baru => 'Baru',
            self::Draf => 'Draf',
            self::Diajukan => 'Diajukan',
            self::Menunggu => 'Menunggu',
            self::MenungguPersetujuan => 'Menunggu persetujuan',
            self::Aktif => 'Aktif',
            self::Belum => 'Belum dibayar',
            self::Sebagian => 'Dibayar sebagian',
            self::Lunas => 'Lunas',
            self::Diposting => 'Terposting',
            self::Dibayar => 'Dibayar',
            self::Diterima => 'Diterima',
            self::Diverifikasi => 'Diverifikasi',
            self::Disetujui => 'Disetujui',
            self::Disahkan => 'Disahkan',
            self::Selesai => 'Selesai',
            self::Terutang => 'Terutang',
            self::Disetor => 'Disetor',
            self::Kedaluwarsa => 'Kedaluwarsa',
            self::Gagal => 'Gagal',
            self::Ditolak => 'Ditolak',
            self::Dibatalkan => 'Dibatalkan',
            self::Batal => 'Dibatalkan (void)',
            self::Dilepas => 'Dilepas',
            self::Tutup => 'Ditutup',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Lunas, self::Diposting, self::Dibayar, self::Diterima, self::Diverifikasi, self::Disetujui,
            self::Disahkan, self::Selesai, self::Disetor, self::Aktif => 'success',
            self::Menunggu, self::MenungguPersetujuan, self::Diajukan, self::Sebagian, self::Belum, self::Terutang => 'warning',
            self::Gagal, self::Ditolak, self::Kedaluwarsa => 'danger',
            default => 'gray',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this->getColor()) {
            'success' => Heroicon::OutlinedCheckCircle,
            'warning' => Heroicon::OutlinedClock,
            'danger' => Heroicon::OutlinedXCircle,
            default => Heroicon::OutlinedMinusCircle,
        };
    }
}
