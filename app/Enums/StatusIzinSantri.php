<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Alur surat izin: diajukan → disetujui/ditolak → keluar → kembali. */
enum StatusIzinSantri: string implements HasColor, HasIcon, HasLabel
{
    case Diajukan = 'diajukan';
    case Disetujui = 'disetujui';
    case Ditolak = 'ditolak';
    case Keluar = 'keluar';
    case Kembali = 'kembali';
    case Batal = 'batal';

    public function getLabel(): string
    {
        return match ($this) {
            self::Diajukan => 'Menunggu persetujuan',
            self::Disetujui => 'Disetujui',
            self::Ditolak => 'Ditolak',
            self::Keluar => 'Sedang di luar',
            self::Kembali => 'Sudah kembali',
            self::Batal => 'Dibatalkan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Diajukan => 'warning',
            self::Disetujui => 'info',
            self::Ditolak, self::Batal => 'gray',
            self::Keluar => 'danger',
            self::Kembali => 'success',
        };
    }

    /** Ikon pendamping warna (SPEC §15A.3 butir 3). */
    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Diajukan => Heroicon::OutlinedClock,
            self::Disetujui => Heroicon::OutlinedCheckCircle,
            self::Ditolak => Heroicon::OutlinedXCircle,
            self::Keluar => Heroicon::OutlinedArrowRightStartOnRectangle,
            self::Kembali => Heroicon::OutlinedArrowLeftEndOnRectangle,
            self::Batal => Heroicon::OutlinedNoSymbol,
        };
    }

    /** Izin yang masih berlaku (menghalangi izin baru yang beririsan, mengisi absensi otomatis). */
    public function berjalan(): bool
    {
        return in_array($this, [self::Diajukan, self::Disetujui, self::Keluar], true);
    }

    /** @return list<string> */
    public static function nilaiBerjalan(): array
    {
        return [self::Diajukan->value, self::Disetujui->value, self::Keluar->value];
    }
}
