<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Tindakan yang dipicu ambang poin (SPEC §6.7 BK). Warna selalu disertai ikon (SPEC §15A.3 butir 3). */
enum TindakanDisiplin: string implements HasColor, HasIcon, HasLabel
{
    case TeguranLisan = 'teguran_lisan';
    case TeguranTertulis = 'teguran_tertulis';
    case SuratPanggilan = 'surat_panggilan';
    case Skorsing = 'skorsing';

    public function getLabel(): string
    {
        return match ($this) {
            self::TeguranLisan => 'Teguran lisan',
            self::TeguranTertulis => 'Teguran tertulis',
            self::SuratPanggilan => 'Surat panggilan '.mb_strtolower(istilah('wali')),
            self::Skorsing => 'Rekomendasi skorsing',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::TeguranLisan => 'info',
            self::TeguranTertulis => 'warning',
            self::SuratPanggilan => 'danger',
            self::Skorsing => 'danger',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::TeguranLisan => Heroicon::OutlinedChatBubbleLeftEllipsis,
            self::TeguranTertulis => Heroicon::OutlinedDocumentText,
            self::SuratPanggilan => Heroicon::OutlinedEnvelope,
            self::Skorsing => Heroicon::OutlinedNoSymbol,
        };
    }

    /** Tindakan yang otomatis menerbitkan surat panggilan wali. */
    public function butuhSurat(): bool
    {
        return in_array($this, [self::SuratPanggilan, self::Skorsing], true);
    }
}
