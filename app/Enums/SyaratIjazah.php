<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Syarat bebas tanggungan sebelum ijazah terbit (Tahap 12D-2). Keuangan & akademik selalu aktif; sisanya dipilih per lembaga. */
enum SyaratIjazah: string implements HasLabel
{
    case Tunggakan = 'tunggakan';
    case Akademik = 'akademik';
    case DataDiri = 'data_diri';
    case Perpustakaan = 'perpustakaan';
    case Sarpras = 'sarpras';
    case Asrama = 'asrama';
    case Koperasi = 'koperasi';

    public const WAJIB = [self::Tunggakan, self::Akademik, self::DataDiri];

    public function getLabel(): string
    {
        return match ($this) {
            self::Tunggakan => 'Bebas tunggakan keuangan',
            self::Akademik => 'Kelulusan & rapor lengkap',
            self::DataDiri => 'Data diri lengkap',
            self::Perpustakaan => 'Bebas pinjaman perpustakaan',
            self::Sarpras => 'Bebas pinjaman sarpras',
            self::Asrama => 'Sudah keluar kamar asrama',
            self::Koperasi => 'Saldo koperasi tidak minus',
        };
    }

    /** Kelulusan akademik dan data yang dicetak di ijazah tidak bisa didispensasi. */
    public function bisaDispensasi(): bool
    {
        return $this !== self::Akademik && $this !== self::DataDiri;
    }

    public function keuangan(): bool
    {
        return $this === self::Tunggakan || $this === self::Koperasi;
    }
}
