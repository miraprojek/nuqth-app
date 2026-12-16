<?php

namespace App\Filament\Support;

use Filament\Navigation\NavigationGroup;
use Filament\Support\Icons\Heroicon;

/**
 * Enam grup navigasi panel (SPEC §15A.5 A). "Ringkasan & Pesan" tanpa grup (selalu di atas).
 * Label dievaluasi saat render (bukan saat boot) agar istilah dari pengaturan dipakai
 * dan provider tidak menyentuh DB sebelum migrasi.
 *
 * UI v2 (SPEC v1.3 §15A.5, D-113): tiap grup punya ikon → di desktop Filament merender grup sebagai
 * tombol ikon rel + flyout berisi seluruh menu grup (badge, status aktif tetap). Label pendek dipakai tab pil topbar.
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

    /** Label ringkas untuk tab pil topbar (≥ 1280 px). */
    public function labelPendek(): string
    {
        return match ($this) {
            self::Akademik => 'Akademik',
            self::Pembinaan => 'Pembinaan',
            self::Keuangan => 'Keuangan',
            self::Sdm => 'SDM & Layanan',
            self::Sistem => 'AI & Sistem',
        };
    }

    public function ikon(): Heroicon
    {
        return match ($this) {
            self::Akademik => Heroicon::OutlinedAcademicCap,
            self::Pembinaan => Heroicon::OutlinedUserGroup,
            self::Keuangan => Heroicon::OutlinedBanknotes,
            self::Sdm => Heroicon::OutlinedBuildingOffice2,
            self::Sistem => Heroicon::OutlinedSparkles,
        };
    }

    /** Case untuk label grup yang sudah dievaluasi (dipakai tab pil). */
    public static function dariLabel(?string $label): ?self
    {
        foreach (self::cases() as $case) {
            if ($case->label() === $label) {
                return $case;
            }
        }

        return null;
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
                ->icon($case->ikon())
                ->collapsible();
        }

        return $grup;
    }
}
