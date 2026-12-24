<?php

namespace App\Support\Keuangan;

use App\Enums\JenisOrang;
use App\Enums\StatusKartuRfid;
use App\Models\KartuRfid;
use App\Models\Pegawai;
use App\Models\PegawaiBelanja;
use App\Support\Koperasi\PinBelanja;

/** Identifikasi pegawai di kasir koperasi (D-217): kartu RFID aktif atau NIY. Pegawai nonaktif dan kartu hilang tidak dikenali. */
final class KartuPegawai
{
    public static function cari(string $kode): ?Pegawai
    {
        $kode = trim($kode);

        if ($kode === '') {
            return null;
        }

        $q = fn () => Pegawai::query()->withoutGlobalScopes(['unit'])->where('is_aktif', true);
        $uid = KartuRfid::normalisasiUid($kode);
        $kartu = $uid === null ? null : KartuRfid::query()->withoutGlobalScopes()->where('uid', $uid)->where('status', StatusKartuRfid::Aktif->value)->where('pemilik_type', JenisOrang::Pegawai->value)->first();

        return ($kartu === null ? null : $q()->whereKey($kartu->pemilik_id)->first()) ?? $q()->where('niy', $kode)->first();
    }

    /**
     * Ringkasan untuk layar kasir, tanpa data pribadi.
     *
     * @return array{pegawai_id: int, nama: string, niy: string|null, saldo: int, pin: string}
     */
    public static function ringkas(Pegawai $p): array
    {
        return ['pegawai_id' => $p->id, 'nama' => $p->nama(), 'niy' => $p->niy, 'saldo' => SaldoPegawai::saldo($p->id), 'pin' => PinBelanja::status(PegawaiBelanja::query()->where('pegawai_id', $p->id)->first())];
    }
}
