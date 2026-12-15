<?php

namespace App\Accounting\PostingRules;

use App\Accounting\BarisJurnal;
use App\Accounting\DraftJurnal;
use App\Enums\Dana;
use App\Enums\JenisKas;
use App\Enums\SumberJurnal;

/**
 * Pembukuan harian (SPEC §6.11): kas masuk = D Kas / K lawan; kas keluar = D lawan / K Kas;
 * mutasi (setor/tarik bank, pindah kas) = D Kas/Bank tujuan / K Kas/Bank sumber.
 */
final class TransaksiKas
{
    public static function entri(JenisKas $jenis, string $tanggal, ?int $unitId, int $akunKasId, int $akunLawanId, int $jumlah, Dana $dana, string $keterangan, int $kasId): DraftJurnal
    {
        $baris = match ($jenis) {
            JenisKas::Masuk => [BarisJurnal::debit($akunKasId, $jumlah, $dana, $keterangan), BarisJurnal::kredit($akunLawanId, $jumlah, $dana, $keterangan)],
            JenisKas::Keluar => [BarisJurnal::debit($akunLawanId, $jumlah, $dana, $keterangan), BarisJurnal::kredit($akunKasId, $jumlah, $dana, $keterangan)],
            // Mutasi: akun_kas = sumber, akun_lawan = tujuan.
            JenisKas::Mutasi => [BarisJurnal::debit($akunLawanId, $jumlah, $dana, $keterangan), BarisJurnal::kredit($akunKasId, $jumlah, $dana, $keterangan)],
        };

        return new DraftJurnal($tanggal, $keterangan, SumberJurnal::Kas, $baris, $unitId, 'kas_transaksi', $kasId);
    }
}
