<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Jenis surat keluar (Tahap 12G-2, D-224). `umum` = surat Fase 8 dengan alur dan nomor lamanya; selain itu surat resmi yang wajib disahkan orang lain. */
enum JenisSurat: string implements HasLabel
{
    case Umum = 'umum';
    case SkPengurus = 'sk_pengurus';
    case Spa = 'spa';
    case Tugas = 'tugas';
    case Keterangan = 'keterangan';

    /** @return list<self> */
    public static function resmi(): array
    {
        return [self::SkPengurus, self::Spa, self::Tugas, self::Keterangan];
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Umum => 'Surat umum',
            self::SkPengurus => 'SK Pengangkatan Pengurus',
            self::Spa => 'Surat Pemberian Amanah (SPA)',
            self::Tugas => 'Surat Tugas',
            self::Keterangan => 'Surat Keterangan',
        };
    }

    public function kodeBawaan(): string
    {
        return match ($this) {
            self::Umum => '',
            self::SkPengurus => 'SK-01',
            self::Spa => 'SPA-01',
            self::Tugas => 'ST-01',
            self::Keterangan => 'SKET-01',
        };
    }

    public function verifikasi(): JenisDokumenVerifikasi
    {
        return match ($this) {
            self::Umum => throw new \LogicException('Surat umum memakai kode verifikasinya sendiri.'),
            self::SkPengurus => JenisDokumenVerifikasi::SkPengurus,
            self::Spa => JenisDokumenVerifikasi::Spa,
            self::Tugas => JenisDokumenVerifikasi::SuratTugas,
            self::Keterangan => JenisDokumenVerifikasi::SuratKeterangan,
        };
    }

    /** Cakupan yang aman tampil di halaman publik: tanpa nama penerima dan tanpa perihal. */
    public function cakupanPublik(): string
    {
        return match ($this) {
            self::SkPengurus, self::Spa => 'Kepengurusan lembaga',
            self::Tugas => 'Penugasan pegawai',
            default => 'Keterangan resmi lembaga',
        };
    }
}
