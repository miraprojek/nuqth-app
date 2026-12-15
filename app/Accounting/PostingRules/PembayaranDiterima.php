<?php

namespace App\Accounting\PostingRules;

use App\Accounting\BarisJurnal;
use App\Accounting\DraftJurnal;
use App\Accounting\PetaAkun;
use App\Enums\Dana;
use App\Enums\SumberJurnal;

/**
 * Pembayaran tagihan (SPEC §9 butir 1 & 6): D Kas/Bank / K Piutang Santri, per dana tagihan.
 * Kode unik 2 digit transfer manual ikut masuk kas dan dicatat sebagai pendapatan lain-lain.
 */
final class PembayaranDiterima
{
    /**
     * @param  list<array{jumlah: int, dana: Dana}>  $alokasi
     */
    public static function entri(PetaAkun $akun, string $tanggal, int $unitId, int $akunKasId, array $alokasi, int $kodeUnik, string $keterangan, int $pembayaranId, ?int $santriId = null): DraftJurnal
    {
        $perDana = [];

        foreach ($alokasi as $a) {
            if ($a['jumlah'] > 0) {
                $perDana[$a['dana']->value] = ($perDana[$a['dana']->value] ?? 0) + $a['jumlah'];
            }
        }

        $baris = [];

        foreach ($perDana as $dana => $jumlah) {
            $tambahan = $dana === Dana::TanpaPembatasan->value ? $kodeUnik : 0;
            $baris[] = BarisJurnal::debit($akunKasId, $jumlah + $tambahan, Dana::from($dana), $keterangan, $santriId);
        }

        if ($kodeUnik > 0 && ! isset($perDana[Dana::TanpaPembatasan->value])) {
            $baris[] = BarisJurnal::debit($akunKasId, $kodeUnik, Dana::TanpaPembatasan, 'Kode unik transfer');
        }

        foreach ($perDana as $dana => $jumlah) {
            $baris[] = BarisJurnal::kredit($akun->id(PetaAkun::PIUTANG_SANTRI), $jumlah, Dana::from($dana), $keterangan, $santriId);
        }

        if ($kodeUnik > 0) {
            $baris[] = BarisJurnal::kredit($akun->id(PetaAkun::PENDAPATAN_LAIN), $kodeUnik, Dana::TanpaPembatasan, 'Kode unik transfer');
        }

        return new DraftJurnal($tanggal, $keterangan, SumberJurnal::Pembayaran, $baris, $unitId, 'pembayaran', $pembayaranId);
    }
}
