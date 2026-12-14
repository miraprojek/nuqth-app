<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Jenis surat izin santri (SPEC §7.3 `izin_santri`). */
enum JenisIzinSantri: string implements HasLabel
{
    case Keluar = 'keluar';
    case Pulang = 'pulang';
    case Sakit = 'sakit';

    public function getLabel(): string
    {
        return match ($this) {
            self::Keluar => 'Izin keluar',
            self::Pulang => 'Izin pulang',
            self::Sakit => 'Izin sakit',
        };
    }

    /** Status kehadiran yang otomatis diisikan selama izin berjalan. */
    public function statusKehadiran(): StatusKehadiran
    {
        return $this === self::Sakit ? StatusKehadiran::Sakit : StatusKehadiran::Izin;
    }
}
