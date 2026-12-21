<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Tipe rombel murni (Tahap 12B, D-135): satu santri boleh punya paling banyak satu rombel aktif per tipe.
 * Rombel pondok hanya memuat mapel kepesantrenan; rombel formal hanya mapel umum/kejuruan + kokurikuler P5.
 */
enum TipeRombel: string implements HasLabel
{
    case PondokTmi = 'pondok_tmi';
    case Formal = 'formal';

    public function getLabel(): string
    {
        return match ($this) {
            self::PondokTmi => 'Pondok / TMI',
            self::Formal => 'Formal',
        };
    }

    /** Tipe bawaan rombel di unit berjenjang ini. */
    public static function bawaan(?Jenjang $jenjang): self
    {
        return match ($jenjang) {
            Jenjang::Tmi, Jenjang::Diniyah => self::PondokTmi,
            default => self::Formal,
        };
    }

    /** Aturan kemurnian rombel: rumpun mapel ini boleh diajarkan di rombel bertipe ini. */
    public function menerima(RumpunMapel $rumpun): bool
    {
        return $rumpun->tipeRombel() === $this;
    }

    /** @return list<string> nilai rumpun yang boleh diajarkan di rombel ini */
    public function rumpun(): array
    {
        return array_values(array_map(
            fn (RumpunMapel $r): string => $r->value,
            array_filter(RumpunMapel::cases(), fn (RumpunMapel $r): bool => $this->menerima($r)),
        ));
    }
}
