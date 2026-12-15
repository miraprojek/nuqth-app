<?php

namespace App\Accounting\PostingRules;

use App\Accounting\DraftJurnal;
use App\Accounting\PetaAkun;
use App\Enums\SumberJurnal;

/** Pinjaman pegawai: pencairan D Piutang Pegawai / K Kas; angsuran tunai D Kas / K Piutang Pegawai. */
final class PinjamanPegawai
{
    public static function pencairan(PetaAkun $akun, string $tanggal, ?int $unitId, int $akunKasId, int $jumlah, string $keterangan, int $pinjamanId): DraftJurnal
    {
        return Sederhana::jurnal(SumberJurnal::Pinjaman, $tanggal, $unitId, $keterangan,
            [[$akun->id(PetaAkun::PIUTANG_PEGAWAI), $jumlah]], [[$akunKasId, $jumlah]], 'pinjaman_pegawai', $pinjamanId);
    }

    public static function angsuranTunai(PetaAkun $akun, string $tanggal, ?int $unitId, int $akunKasId, int $jumlah, string $keterangan, int $angsuranId): DraftJurnal
    {
        return Sederhana::jurnal(SumberJurnal::Pinjaman, $tanggal, $unitId, $keterangan,
            [[$akunKasId, $jumlah]], [[$akun->id(PetaAkun::PIUTANG_PEGAWAI), $jumlah]], 'pinjaman_angsuran', $angsuranId);
    }
}
