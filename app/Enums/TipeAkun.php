<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Tipe akun bagan akun entitas nonlaba (ISAK 35, SPEC §7.6). */
enum TipeAkun: string implements HasLabel
{
    case Aset = 'aset';
    case Liabilitas = 'liabilitas';
    case AsetNetoTanpaPembatasan = 'aset_neto_tanpa_pembatasan';
    case AsetNetoDenganPembatasan = 'aset_neto_dengan_pembatasan';
    case Pendapatan = 'pendapatan';
    case Beban = 'beban';

    public function getLabel(): string
    {
        return match ($this) {
            self::Aset => 'Aset',
            self::Liabilitas => 'Liabilitas',
            self::AsetNetoTanpaPembatasan => 'Aset neto tanpa pembatasan',
            self::AsetNetoDenganPembatasan => 'Aset neto dengan pembatasan',
            self::Pendapatan => 'Pendapatan',
            self::Beban => 'Beban',
        };
    }

    /** Saldo normal bawaan (akun kontra boleh berbeda, mis. potongan pendapatan = debit). */
    public function normalBawaan(): string
    {
        return in_array($this, [self::Aset, self::Beban], true) ? 'debit' : 'kredit';
    }

    public function isAsetNeto(): bool
    {
        return in_array($this, [self::AsetNetoTanpaPembatasan, self::AsetNetoDenganPembatasan], true);
    }

    /** Akun nominal (ditutup ke aset neto di akhir tahun). */
    public function isNominal(): bool
    {
        return in_array($this, [self::Pendapatan, self::Beban], true);
    }

    /** Kelompok arus kas bawaan untuk lawan transaksi kas (metode langsung). */
    public function arusKasBawaan(): string
    {
        return match ($this) {
            self::AsetNetoTanpaPembatasan, self::AsetNetoDenganPembatasan => 'pendanaan',
            default => 'operasi',
        };
    }
}
