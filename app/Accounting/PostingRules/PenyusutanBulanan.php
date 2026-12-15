<?php

namespace App\Accounting\PostingRules;

use App\Accounting\BarisJurnal;
use App\Accounting\DraftJurnal;
use App\Accounting\PetaAkun;
use App\Enums\Dana;
use App\Enums\SumberJurnal;

/**
 * Penyusutan bulanan garis lurus (SPEC §9 butir 1): D Beban Penyusutan / K Akumulasi Penyusutan,
 * satu baris per aset, dipisah per dana sumber perolehan aset.
 */
final class PenyusutanBulanan
{
    /**
     * Beban penyusutan satu bulan: (harga − residu) / umur, dibulatkan; bulan terakhir menghabiskan sisa.
     */
    public static function jumlahBulan(int $harga, int $residu, int $umurBulan, int $akumulasi): int
    {
        if ($umurBulan <= 0) {
            return 0;
        }

        $dapatDisusutkan = max(0, $harga - $residu);
        $sisa = max(0, $dapatDisusutkan - $akumulasi);

        return min($sisa, (int) round($dapatDisusutkan / $umurBulan));
    }

    /**
     * @param  list<array{nama: string, jumlah: int, dana: Dana}>  $aset
     */
    public static function entri(PetaAkun $akun, string $tanggal, ?int $unitId, array $aset, string $periodeLabel, int $sumberId): DraftJurnal
    {
        $baris = [];

        foreach ($aset as $a) {
            if ($a['jumlah'] <= 0) {
                continue;
            }

            $baris[] = BarisJurnal::debit($akun->id(PetaAkun::BEBAN_PENYUSUTAN), $a['jumlah'], $a['dana'], "Penyusutan {$a['nama']}");
            $baris[] = BarisJurnal::kredit($akun->id(PetaAkun::AKUMULASI_PENYUSUTAN), $a['jumlah'], $a['dana'], "Penyusutan {$a['nama']}");
        }

        return new DraftJurnal($tanggal, "Penyusutan aset tetap {$periodeLabel}", SumberJurnal::Penyusutan, $baris, $unitId, 'penyusutan', $sumberId);
    }
}
