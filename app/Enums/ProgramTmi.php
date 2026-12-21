<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Program rombel pondok: Biasa 6 tahun (I–VI) atau Intensif 3 tahun (1 Int → 3 Int → 6 Int). */
enum ProgramTmi: string implements HasLabel
{
    case Biasa = 'biasa';
    case Intensif = 'intensif';

    /** Tingkat rombel tiap program, berurutan. */
    public const TINGKAT = ['biasa' => [1, 2, 3, 4, 5, 6], 'intensif' => [1, 3, 6]];

    private const ROMAWI = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI'];

    public function getLabel(): string
    {
        return match ($this) {
            self::Biasa => 'Biasa (6 tahun)',
            self::Intensif => 'Intensif (3 tahun)',
        };
    }

    /** @return list<int> */
    public function tingkat(): array
    {
        return self::TINGKAT[$this->value];
    }

    /** Tingkat berikutnya (Biasa +1, Intensif 1 → 3 → 6); null bila sudah tingkat akhir. */
    public function berikutnya(int $tingkat): ?int
    {
        foreach ($this->tingkat() as $t) {
            if ($t > $tingkat) {
                return $t;
            }
        }

        return null;
    }

    /** Kelas formal yang sejajar: I–VI → 7–12; 1/3/6 Int → 10/11/12. */
    public function tingkatFormal(int $tingkat): ?int
    {
        return $this === self::Biasa
            ? ($tingkat >= 1 && $tingkat <= 6 ? $tingkat + 6 : null)
            : ([1 => 10, 3 => 11, 6 => 12][$tingkat] ?? null);
    }

    /** Mis. "Kelas IV" atau "3 Int". */
    public function labelTingkat(int $tingkat): string
    {
        return $this === self::Intensif ? "{$tingkat} Int" : 'Kelas '.self::romawi($tingkat);
    }

    public static function romawi(int $tingkat): string
    {
        return self::ROMAWI[$tingkat] ?? (string) $tingkat;
    }
}
