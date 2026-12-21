<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Alur naskah soal ujian tulis (Tahap 12C-2). */
enum StatusNaskah: string implements HasLabel
{
    case Belum = 'belum';
    case Dikirim = 'dikirim';
    case Review = 'review';
    case Revisi = 'revisi';
    case Disetujui = 'disetujui';
    case Digandakan = 'digandakan';

    public function getLabel(): string
    {
        return match ($this) {
            self::Belum => 'Belum dikirim',
            self::Dikirim => 'Dikirim',
            self::Review => 'Ditelaah',
            self::Revisi => 'Perlu revisi',
            self::Disetujui => 'Disetujui',
            self::Digandakan => 'Digandakan',
        };
    }

    /** Jenis lencana `<x-nq.status>`. */
    public function lencana(): string
    {
        return match ($this) {
            self::Belum => 'netral',
            self::Dikirim, self::Review => 'info',
            self::Revisi => 'danger',
            self::Disetujui, self::Digandakan => 'ok',
        };
    }

    /** Pembuat boleh mengunggah berkas baru. */
    public function bisaDikirim(): bool
    {
        return in_array($this, [self::Belum, self::Dikirim, self::Revisi], true);
    }

    public function siapCetak(): bool
    {
        return in_array($this, [self::Disetujui, self::Digandakan], true);
    }
}
