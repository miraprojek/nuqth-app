<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum JenisBerkasAlumni: string implements HasLabel
{
    case Ijazah = 'ijazah';
    case Transkrip = 'transkrip';
    case Skl = 'skl';
    case Lainnya = 'lainnya';

    public function getLabel(): string
    {
        return match ($this) {
            self::Ijazah => 'Ijazah',
            self::Transkrip => 'Transkrip nilai',
            self::Skl => 'Surat Keterangan Lulus',
            self::Lainnya => 'Lainnya',
        };
    }
}
