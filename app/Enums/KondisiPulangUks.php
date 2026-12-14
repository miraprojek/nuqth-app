<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Kondisi santri saat meninggalkan UKS. Dijemput wali & dirujuk RS = prioritas (SPEC §6.7 UKS). Warna selalu disertai ikon (SPEC §15A.3 butir 3). */
enum KondisiPulangUks: string implements HasColor, HasIcon, HasLabel
{
    case KembaliKelas = 'kembali_kelas';
    case IstirahatAsrama = 'istirahat_asrama';
    case DijemputWali = 'dijemput_wali';
    case DirujukRs = 'dirujuk_rs';

    public function getLabel(): string
    {
        return match ($this) {
            self::KembaliKelas => 'Kembali ke kelas',
            self::IstirahatAsrama => 'Istirahat di asrama',
            self::DijemputWali => 'Dijemput '.mb_strtolower(istilah('wali')),
            self::DirujukRs => 'Dirujuk ke RS/Puskesmas',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::KembaliKelas => 'success',
            self::IstirahatAsrama => 'info',
            self::DijemputWali => 'warning',
            self::DirujukRs => 'danger',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::KembaliKelas => Heroicon::OutlinedArrowUturnLeft,
            self::IstirahatAsrama => Heroicon::OutlinedHome,
            self::DijemputWali => Heroicon::OutlinedTruck,
            self::DirujukRs => Heroicon::OutlinedBuildingOffice2,
        };
    }

    /** Dijemput wali & dirujuk RS = notifikasi prioritas (SPEC §6.7). */
    public function prioritas(): bool
    {
        return $this === self::DijemputWali || $this === self::DirujukRs;
    }
}
