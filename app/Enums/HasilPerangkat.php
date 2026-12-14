<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Hasil satu tempel kartu / pengenalan wajah di perangkat. */
enum HasilPerangkat: string implements HasColor, HasLabel
{
    case AbsenHarian = 'absen_harian';
    case Kedatangan = 'kedatangan';
    case PegawaiMasuk = 'pegawai_masuk';
    case PegawaiPulang = 'pegawai_pulang';
    case SudahTercatat = 'sudah_tercatat';
    case Ditolak = 'ditolak';
    case TidakDikenali = 'tidak_dikenali';

    public function getLabel(): string
    {
        return match ($this) {
            self::AbsenHarian => 'Hadir (absen harian)',
            self::Kedatangan => 'Kedatangan',
            self::PegawaiMasuk => 'Masuk',
            self::PegawaiPulang => 'Pulang',
            self::SudahTercatat => 'Sudah tercatat',
            self::Ditolak => 'Ditolak',
            self::TidakDikenali => 'Tidak dikenali',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::SudahTercatat => 'gray',
            self::Ditolak, self::TidakDikenali => 'danger',
            default => 'success',
        };
    }

    public function berhasil(): bool
    {
        return ! in_array($this, [self::Ditolak, self::TidakDikenali], true);
    }
}
