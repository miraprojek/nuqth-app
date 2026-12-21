<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Rantai penjagaan amplop naskah: bergerak maju satu arah (Tahap 12C-2). */
enum KejadianAmplop: string implements HasLabel
{
    case Disegel = 'disegel';
    case Diambil = 'diambil';
    case Dibuka = 'dibuka';
    case Dikembalikan = 'dikembalikan';
    case Diterima = 'diterima';

    public function getLabel(): string
    {
        return match ($this) {
            self::Disegel => 'Disegel',
            self::Diambil => 'Diambil pengawas',
            self::Dibuka => 'Dibuka di ruang',
            self::Dikembalikan => 'Dikembalikan',
            self::Diterima => 'Diterima panitia',
        };
    }

    /** Jenis lencana `<x-nq.status>`. */
    public function lencana(): string
    {
        return match ($this) {
            self::Disegel => 'netral',
            self::Diambil, self::Dibuka => 'info',
            self::Dikembalikan => 'warn',
            self::Diterima => 'ok',
        };
    }

    public function berikut(): ?self
    {
        return self::cases()[(int) array_search($this, self::cases(), true) + 1] ?? null;
    }
}
