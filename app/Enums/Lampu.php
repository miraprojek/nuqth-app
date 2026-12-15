<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Lampu lalu lintas Papan Kendali (SPEC §9 butir 5, §15A.3 butir 3): selalu tampil dengan ikon + teks.
 */
enum Lampu: string implements HasLabel
{
    case Merah = 'merah';
    case Kuning = 'kuning';
    case Hijau = 'hijau';

    public function getLabel(): string
    {
        return match ($this) {
            self::Merah => 'Bermasalah',
            self::Kuning => 'Perlu perhatian',
            self::Hijau => 'Aman',
        };
    }

    /** Jenis lencana komponen <x-nq.status>. */
    public function jenis(): string
    {
        return match ($this) {
            self::Merah => 'danger',
            self::Kuning => 'warn',
            self::Hijau => 'ok',
        };
    }

    /** Simbol teks yang dibaca tanpa warna (✕ / ! / ✓). */
    public function simbol(): string
    {
        return match ($this) {
            self::Merah => '✕',
            self::Kuning => '!',
            self::Hijau => '✓',
        };
    }

    public function bobot(): int
    {
        return match ($this) {
            self::Merah => 0,
            self::Kuning => 1,
            self::Hijau => 2,
        };
    }
}
