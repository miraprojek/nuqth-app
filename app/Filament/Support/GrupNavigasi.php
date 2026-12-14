<?php

namespace App\Filament\Support;

use Filament\Navigation\NavigationGroup;

/**
 * Enam grup navigasi panel (SPEC §15A.5 A). "Ringkasan & Pesan" tanpa grup (selalu di atas).
 * Label dievaluasi saat render (bukan saat boot) agar istilah dari pengaturan dipakai
 * dan provider tidak menyentuh DB sebelum migrasi.
 */
enum GrupNavigasi
{
    case Akademik;
    case Pembinaan;
    case Keuangan;
    case Sdm;
    case Sistem;

    public function label(): string
    {
        return match ($this) {
            self::Akademik => 'Akademik & Pengajaran',
            self::Pembinaan => 'Pembinaan '.istilah('santri'),
            self::Keuangan => 'Keuangan & Koperasi',
            self::Sdm => 'SDM, Sarpras & Layanan',
            self::Sistem => 'AI Agent & Sistem',
        };
    }

    /**
     * Grup terdaftar untuk panel, dikunci nama case (cara Filament mencocokkan grup enum).
     *
     * @return array<string, NavigationGroup>
     */
    public static function untukPanel(): array
    {
        $grup = [];

        foreach (self::cases() as $case) {
            $grup[$case->name] = NavigationGroup::make()
                ->label(fn (): string => $case->label())
                ->collapsible();
        }

        return $grup;
    }
}
