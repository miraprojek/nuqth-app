<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Status lembar jawaban angket: PROSES → SELESAI, atau DIRESET oleh BK (lembar lama tetap tersimpan). */
enum StatusLembarPotensi: string implements HasLabel
{
    case Proses = 'PROSES';
    case Selesai = 'SELESAI';
    case Direset = 'DIRESET';

    public function getLabel(): string
    {
        return match ($this) {
            self::Proses => 'Sedang mengisi',
            self::Selesai => 'Selesai',
            self::Direset => 'Direset',
        };
    }

    /** Jenis lencana <x-nq.status>. */
    public function nada(): string
    {
        return match ($this) {
            self::Proses => 'info',
            self::Selesai => 'ok',
            self::Direset => 'warn',
        };
    }
}
