<?php

namespace App\Support\Keuangan;

use App\Enums\JenisOrang;
use App\Enums\StatusKartuRfid;
use App\Models\BatasBelanja;
use App\Models\KartuRfid;
use App\Models\KelasSantri;
use App\Models\Santri;
use App\Queries\KartuSantri as QrSantri;
use App\Support\Koperasi\PinBelanja;

/**
 * Identifikasi santri di kasir koperasi (D-091): UID kartu RFID aktif, QR berisi UUID santri, atau NIS.
 * Kartu hilang/nonaktif tidak dikenali agar kartu curian tak dapat dipakai belanja. NIS hanya unik per unit, jadi NIS yang
 * dimiliki lebih dari satu santri aktif juga tidak dikenali (D-233).
 */
final class KartuSantri
{
    public static function cari(string $kode): ?Santri
    {
        $kode = trim($kode);

        if ($kode === '') {
            return null;
        }

        $q = fn () => Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->where('status', 'aktif');

        $uuid = QrSantri::uuid($kode);

        if ($uuid !== null) {
            return $q()->where('uuid', $uuid)->first();
        }

        $uid = KartuRfid::normalisasiUid($kode);

        if ($uid !== null) {
            $kartu = KartuRfid::query()->withoutGlobalScopes()->where('uid', $uid)->where('status', StatusKartuRfid::Aktif->value)
                ->where('pemilik_type', JenisOrang::Santri->value)->first();

            if ($kartu !== null) {
                return $q()->whereKey($kartu->pemilik_id)->first();
            }
        }

        $cocok = $q()->where('nis', $kode)->limit(2)->get();

        return $cocok->count() === 1 ? $cocok->first() : null;
    }

    /** Pesan untuk kasir bila $kode adalah NIS milik lebih dari satu santri aktif; null bila tidak. Panggil setelah cari() gagal. */
    public static function pesanNisGanda(string $kode): ?string
    {
        $kode = trim($kode);
        $ganda = $kode !== '' && Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->where('status', 'aktif')->where('nis', $kode)->count() > 1;

        return $ganda ? "NIS {$kode} dipakai lebih dari satu ".istilah('santri').'. Pindai QR di kartunya.' : null;
    }

    /**
     * Ringkasan untuk layar kasir: tanpa data sensitif (NIK tidak pernah ikut).
     *
     * @return array{santri_id: int, nama: string, nis: string|null, rombel: string, saldo: int, batas_harian: int, sisa_batas: int|null, pin: string}
     */
    public static function ringkas(Santri $s, string $tanggal): array
    {
        return [
            'santri_id' => $s->id, 'nama' => $s->nama, 'nis' => $s->nis,
            'rombel' => $s->rombelAktif()->with(['kelas' => fn ($q) => $q->withoutGlobalScopes()])->get()->map(fn (KelasSantri $r): string => $r->kelas->nama)->implode(' · '),
            'saldo' => SaldoSantri::saldo($s->id), 'batas_harian' => SaldoSantri::batasHarian($s->id), 'sisa_batas' => SaldoSantri::sisaBatas($s->id, $tanggal),
            'pin' => PinBelanja::status(BatasBelanja::query()->where('santri_id', $s->id)->first()),
        ];
    }
}
