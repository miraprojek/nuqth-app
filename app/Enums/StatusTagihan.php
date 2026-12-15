<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Status tagihan santri (SPEC §7.6). Warna selalu disertai ikon (§15A.3). */
enum StatusTagihan: string implements HasColor, HasIcon, HasLabel
{
    case Belum = 'belum';
    case Sebagian = 'sebagian';
    case Lunas = 'lunas';
    case Batal = 'batal';

    public function getLabel(): string
    {
        return match ($this) {
            self::Belum => 'Belum bayar',
            self::Sebagian => 'Dibayar sebagian',
            self::Lunas => 'Lunas',
            self::Batal => 'Dibatalkan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Belum => 'danger',
            self::Sebagian => 'warning',
            self::Lunas => 'success',
            self::Batal => 'gray',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Belum => Heroicon::OutlinedExclamationCircle,
            self::Sebagian => Heroicon::OutlinedAdjustmentsHorizontal,
            self::Lunas => Heroicon::OutlinedCheckCircle,
            self::Batal => Heroicon::OutlinedNoSymbol,
        };
    }

    /** Status dari angka: sisa = jumlah − diskon − terbayar. */
    public static function dari(int $jumlah, int $diskon, int $terbayar): self
    {
        $sisa = $jumlah - $diskon - $terbayar;

        return match (true) {
            $sisa <= 0 => self::Lunas,
            $terbayar > 0 => self::Sebagian,
            default => self::Belum,
        };
    }
}
