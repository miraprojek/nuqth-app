<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;
use Illuminate\Support\Str;

/** Rumpun mata pelajaran (Tahap 12B, D-135) — menentukan rombel tempat mapel diajarkan. */
enum RumpunMapel: string implements HasLabel
{
    case KepesantrenanTmi = 'kepesantrenan_tmi';
    case UmumTerintegrasi = 'umum_terintegrasi';
    case KejuruanFormal = 'kejuruan_formal';

    public function getLabel(): string
    {
        return match ($this) {
            self::KepesantrenanTmi => 'Kepesantrenan / TMI',
            self::UmumTerintegrasi => 'Umum terintegrasi',
            self::KejuruanFormal => 'Kejuruan formal',
        };
    }

    public function tipeRombel(): TipeRombel
    {
        return $this === self::KepesantrenanTmi ? TipeRombel::PondokTmi : TipeRombel::Formal;
    }

    /**
     * Rumpun bawaan mapel yang belum ditandai. Di unit formal hanya kejuruan yang berbeda; di unit pondok
     * mapel diniyah, muatan lokal, dan Bahasa Inggris TMI adalah kepesantrenan.
     */
    public static function bawaan(?Jenjang $jenjang, KelompokMapel $kelompok, string $nama): self
    {
        if ($kelompok === KelompokMapel::Kejuruan) {
            return self::KejuruanFormal;
        }

        if (TipeRombel::bawaan($jenjang) === TipeRombel::Formal) {
            return self::UmumTerintegrasi;
        }

        return $kelompok === KelompokMapel::Umum && ! Str::contains($nama, 'inggris', true)
            ? self::UmumTerintegrasi
            : self::KepesantrenanTmi;
    }
}
