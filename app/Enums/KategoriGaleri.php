<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Kategori foto Galeri Pondok yang tampil sebagai lencana kaca di kartu publik (SPEC §6.16, Fase 10). */
enum KategoriGaleri: string implements HasLabel
{
    case Asrama = 'asrama';
    case Tahfidz = 'tahfidz';
    case Akademik = 'akademik';
    case Fasilitas = 'fasilitas';
    case Kegiatan = 'kegiatan';

    public function getLabel(): string
    {
        return match ($this) {
            self::Asrama => 'Asrama',
            self::Tahfidz => 'Tahfidz',
            self::Akademik => 'Akademik',
            self::Fasilitas => 'Fasilitas',
            self::Kegiatan => 'Kegiatan',
        };
    }

    /** Ikon garis (App\Filament\Support\IkonGaris) untuk lencana kategori. */
    public function ikon(): string
    {
        return match ($this) {
            self::Asrama => 'kamar',
            self::Tahfidz => 'tahfidz',
            self::Akademik => 'nilai',
            self::Fasilitas => 'gedung',
            self::Kegiatan => 'kalender',
        };
    }
}
