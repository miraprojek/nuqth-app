<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Status bersama modul Komunikasi & Layanan (Fase 8, D-103). Setiap Action membatasi status yang sah bagi modulnya. Warna selalu disertai ikon (SPEC §15A.3 butir 3). */
enum StatusLayanan: string implements HasColor, HasIcon, HasLabel
{
    case Draf = 'draf';
    case Terjadwal = 'terjadwal';
    case Tayang = 'tayang';
    case Baru = 'baru';
    case Dijawab = 'dijawab';
    case Diproses = 'diproses';
    case Didisposisi = 'didisposisi';
    case Dibaca = 'dibaca';
    case Ditugaskan = 'ditugaskan';
    case Dikerjakan = 'dikerjakan';
    case Diajukan = 'diajukan';
    case Disetujui = 'disetujui';
    case Dipinjam = 'dipinjam';
    case Dikembalikan = 'dikembalikan';
    case Dijadwalkan = 'dijadwalkan';
    case Dibuka = 'dibuka';
    case Terbuka = 'terbuka';
    case Terbit = 'terbit';
    case Ditindak = 'ditindak';
    case Diabaikan = 'diabaikan';
    case Ditolak = 'ditolak';
    case Ditutup = 'ditutup';
    case Dihitung = 'dihitung';
    case Selesai = 'selesai';
    case Dibatalkan = 'dibatalkan';
    case Disahkan = 'disahkan';
    case Dicabut = 'dicabut';
    case Diganti = 'diganti';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draf => 'Draf',
            self::Terjadwal => 'Terjadwal',
            self::Tayang => 'Tayang',
            self::Baru => 'Baru',
            self::Dijawab => 'Dijawab',
            self::Diproses => 'Diproses',
            self::Didisposisi => 'Didisposisi',
            self::Dibaca => 'Dibaca',
            self::Ditugaskan => 'Ditugaskan',
            self::Dikerjakan => 'Dikerjakan',
            self::Diajukan => 'Diajukan',
            self::Disetujui => 'Disetujui',
            self::Dipinjam => 'Dipinjam',
            self::Dikembalikan => 'Dikembalikan',
            self::Dijadwalkan => 'Dijadwalkan',
            self::Dibuka => 'Dibuka',
            self::Terbuka => 'Terbuka',
            self::Terbit => 'Terbit',
            self::Ditindak => 'Ditindak',
            self::Diabaikan => 'Diabaikan',
            self::Ditolak => 'Ditolak',
            self::Ditutup => 'Ditutup',
            self::Dihitung => 'Dihitung',
            self::Selesai => 'Selesai',
            self::Dibatalkan => 'Dibatalkan',
            self::Disahkan => 'Disahkan',
            self::Dicabut => 'Dicabut',
            self::Diganti => 'Diganti',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draf => 'gray',
            self::Terjadwal => 'info',
            self::Tayang => 'success',
            self::Baru => 'danger',
            self::Dijawab => 'info',
            self::Diproses => 'warning',
            self::Didisposisi => 'info',
            self::Dibaca => 'info',
            self::Ditugaskan => 'info',
            self::Dikerjakan => 'warning',
            self::Diajukan => 'warning',
            self::Disetujui => 'success',
            self::Dipinjam => 'warning',
            self::Dikembalikan => 'success',
            self::Dijadwalkan => 'info',
            self::Dibuka => 'success',
            self::Terbuka => 'warning',
            self::Terbit => 'success',
            self::Ditindak => 'success',
            self::Diabaikan => 'gray',
            self::Ditolak => 'danger',
            self::Ditutup => 'gray',
            self::Dihitung => 'success',
            self::Selesai => 'success',
            self::Dibatalkan => 'gray',
            self::Disahkan => 'success',
            self::Dicabut => 'danger',
            self::Diganti => 'gray',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Draf => Heroicon::OutlinedPencilSquare,
            self::Terjadwal => Heroicon::OutlinedCalendarDays,
            self::Tayang => Heroicon::OutlinedMegaphone,
            self::Baru => Heroicon::OutlinedBellAlert,
            self::Dijawab => Heroicon::OutlinedChatBubbleLeftEllipsis,
            self::Diproses => Heroicon::OutlinedArrowPath,
            self::Didisposisi => Heroicon::OutlinedArrowUturnRight,
            self::Dibaca => Heroicon::OutlinedEye,
            self::Ditugaskan => Heroicon::OutlinedUserCircle,
            self::Dikerjakan => Heroicon::OutlinedWrenchScrewdriver,
            self::Diajukan => Heroicon::OutlinedPaperAirplane,
            self::Disetujui => Heroicon::OutlinedHandThumbUp,
            self::Dipinjam => Heroicon::OutlinedArrowRightCircle,
            self::Dikembalikan => Heroicon::OutlinedArrowLeftCircle,
            self::Dijadwalkan => Heroicon::OutlinedCalendarDays,
            self::Dibuka => Heroicon::OutlinedLockOpen,
            self::Terbuka => Heroicon::OutlinedLockOpen,
            self::Terbit => Heroicon::OutlinedDocumentCheck,
            self::Ditindak => Heroicon::OutlinedShieldCheck,
            self::Diabaikan => Heroicon::OutlinedMinusCircle,
            self::Ditolak => Heroicon::OutlinedXCircle,
            self::Ditutup => Heroicon::OutlinedLockClosed,
            self::Dihitung => Heroicon::OutlinedCalculator,
            self::Selesai => Heroicon::OutlinedCheckCircle,
            self::Dibatalkan => Heroicon::OutlinedNoSymbol,
            self::Disahkan => Heroicon::OutlinedCheckBadge,
            self::Dicabut => Heroicon::OutlinedXCircle,
            self::Diganti => Heroicon::OutlinedArrowPathRoundedSquare,
        };
    }
}
