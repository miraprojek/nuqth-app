<?php

namespace App\Enums;

use App\Models\Kelas;
use Filament\Support\Contracts\HasLabel;

/** Jalur silabus (Tahap 12B): TMI Biasa, TMI Intensif, atau sekolah formal (Kurikulum Merdeka). */
enum JalurKurikulum: string implements HasLabel
{
    case Biasa = 'biasa';
    case Intensif = 'intensif';
    case Formal = 'formal';

    public function getLabel(): string
    {
        return match ($this) {
            self::Biasa => 'TMI Biasa',
            self::Intensif => 'TMI Intensif',
            self::Formal => 'Formal (Kurikulum Merdeka)',
        };
    }

    public static function dariKelas(Kelas $kelas): self
    {
        return $kelas->tipe_rombel === TipeRombel::Formal ? self::Formal : self::from(($kelas->program ?? ProgramTmi::Biasa)->value);
    }

    public function tipeRombel(): TipeRombel
    {
        return $this === self::Formal ? TipeRombel::Formal : TipeRombel::PondokTmi;
    }

    /** Mis. "Kelas V", "6 Int", "Kelas 7–9". */
    public function labelTingkat(int $tingkat, ?int $sampai = null): string
    {
        if ($this === self::Formal) {
            return "Kelas {$tingkat}".($sampai !== null && $sampai > $tingkat ? "–{$sampai}" : '');
        }

        return ProgramTmi::from($this->value)->labelTingkat($tingkat);
    }
}
