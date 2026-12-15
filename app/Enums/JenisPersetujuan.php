<?php

namespace App\Enums;

use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Jenis persetujuan keuangan (SPEC §5.2 pemisahan tugas, §9). */
enum JenisPersetujuan: string implements HasIcon, HasLabel
{
    case TransaksiBesar = 'transaksi_besar';
    case Pembatalan = 'pembatalan';
    case TutupBuku = 'tutup_buku';

    public function getLabel(): string
    {
        return match ($this) {
            self::TransaksiBesar => 'Transaksi besar',
            self::Pembatalan => 'Pembatalan (void)',
            self::TutupBuku => 'Tutup buku',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::TransaksiBesar => Heroicon::OutlinedBanknotes,
            self::Pembatalan => Heroicon::OutlinedArrowUturnLeft,
            self::TutupBuku => Heroicon::OutlinedLockClosed,
        };
    }
}
