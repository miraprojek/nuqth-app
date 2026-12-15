<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Alur surat panggilan wali: draf → terbit (nomor + PDF) → terkirim → selesai. Warna selalu disertai ikon (SPEC §15A.3 butir 3). */
enum StatusSuratPanggilan: string implements HasColor, HasIcon, HasLabel
{
    case Draf = 'draf';
    case Terbit = 'terbit';
    case Terkirim = 'terkirim';
    case Selesai = 'selesai';
    case Batal = 'batal';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draf => 'Draf',
            self::Terbit => 'Terbit, belum dikirim',
            self::Terkirim => 'Terkirim ke '.mb_strtolower(istilah('wali')),
            self::Selesai => 'Selesai',
            self::Batal => 'Dibatalkan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draf => 'info',
            self::Terbit => 'warning',
            self::Terkirim => 'primary',
            self::Selesai => 'success',
            self::Batal => 'gray',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Draf => Heroicon::OutlinedPencil,
            self::Terbit => Heroicon::OutlinedDocumentCheck,
            self::Terkirim => Heroicon::OutlinedPaperAirplane,
            self::Selesai => Heroicon::OutlinedCheckCircle,
            self::Batal => Heroicon::OutlinedNoSymbol,
        };
    }

    /** Masih berjalan (menghalangi surat otomatis ganda untuk santri yang sama). */
    public function berjalan(): bool
    {
        return in_array($this, [self::Draf, self::Terbit, self::Terkirim], true);
    }
}
