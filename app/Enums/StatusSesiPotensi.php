<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Siklus sesi angket potensi: DRAFT → AKTIF → DITUTUP. */
enum StatusSesiPotensi: string implements HasLabel
{
    case Draft = 'DRAFT';
    case Aktif = 'AKTIF';
    case Ditutup = 'DITUTUP';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::Aktif => 'Aktif',
            self::Ditutup => 'Ditutup',
        };
    }

    /** Jenis lencana <x-nq.status>. */
    public function nada(): string
    {
        return match ($this) {
            self::Draft => 'info',
            self::Aktif => 'ok',
            self::Ditutup => 'warn',
        };
    }
}
