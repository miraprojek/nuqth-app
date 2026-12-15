<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum JenisPerangkat: string implements HasLabel
{
    case Kiosk = 'kiosk';
    case PembacaRfid = 'pembaca_rfid';
    case LayarBel = 'layar_bel'; // Fase 8: layar bel/info, berbunyi sesuai jadwal
    case BukuTamu = 'buku_tamu'; // Fase 8: tablet buku tamu di pos/kantor

    public function getLabel(): string
    {
        return match ($this) {
            self::Kiosk => 'Tablet kiosk (wajah + kartu)',
            self::PembacaRfid => 'Pembaca kartu RFID',
            self::LayarBel => 'Layar bel & info',
            self::BukuTamu => 'Tablet buku tamu',
        };
    }

    /** Perangkat berlayar yang diaktifkan lewat tautan sekali pakai (cookie), bukan token Bearer. */
    public function berlayar(): bool
    {
        return $this !== self::PembacaRfid;
    }

    /** Nama rute layar perangkat setelah aktivasi. */
    public function ruteLayar(): string
    {
        return match ($this) {
            self::LayarBel => 'layar-bel',
            self::BukuTamu => 'buku-tamu.kiosk',
            default => 'kiosk',
        };
    }
}
