<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Alur surat izin: diajukan → disetujui/ditolak → keluar → kembali. */
enum StatusIzinSantri: string implements HasColor, HasLabel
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
