<?php

namespace App\Queries\Koperasi;

use App\Accounting\PetaAkun;
use App\Models\PeriodeAkuntansi;
use App\Queries\Keuangan\SaldoAkun;
use Illuminate\Database\Query\Builder;

/**
 * Hasil usaha koperasi dan laundry dari `jurnal_baris` (D-213): satu rumus untuk SHU dan laporan. Selisih kas hanya dari jurnal shift,
 * karena akun yang sama juga dipakai opname kas bendahara.
 */
final class HasilUsaha
{
    /**
     * @param  int|null  $unitId  null = semua unit
     * @return array{pendapatan: int, hpp: int, selisih_persediaan: int, selisih_kas: int, beban_operasional: int, hasil: int}
     */
    public static function hitung(string $dari, string $sampai, ?int $unitId): array
    {
        $bersih = self::bersih(SaldoAkun::baris($dari, $sampai, $unitId, tanpaPenutupan: true));
        $r = [
            'pendapatan' => -$bersih(PetaAkun::PENDAPATAN_KOPERASI), 'hpp' => $bersih(PetaAkun::HPP_KOPERASI), 'selisih_persediaan' => $bersih(PetaAkun::BEBAN_SELISIH_PERSEDIAAN),
            'selisih_kas' => $bersih(PetaAkun::BEBAN_SELISIH_KAS), 'beban_operasional' => $bersih(PetaAkun::BEBAN_OPERASIONAL_KOPERASI),
        ];

        return [...$r, 'hasil' => $r['pendapatan'] - $r['hpp'] - $r['selisih_persediaan'] - $r['selisih_kas'] - $r['beban_operasional']];
    }

    /** Pendapatan outlet tanpa unit: tidak masuk SHU unit mana pun, jadi harus terlihat. */
    public static function pendapatanTanpaUnit(string $dari, string $sampai): int
    {
        return -self::bersih(SaldoAkun::baris($dari, $sampai, tanpaPenutupan: true)->whereNull('jb.unit_id'))(PetaAkun::PENDAPATAN_KOPERASI);
    }

    /** Alasan tahun buku belum final, atau null bila SHU boleh disusun. */
    public static function belumDitutup(int $tahun): ?string
    {
        if (! PeriodeAkuntansi::query()->where('tahun', $tahun)->where('bulan', 12)->where('status', PeriodeAkuntansi::DITUTUP)->exists()) {
            return "Tahun buku {$tahun} belum ditutup. Tutup buku sampai Desember {$tahun} dulu.";
        }

        $terbuka = PeriodeAkuntansi::query()->where('tahun', '<=', $tahun)->where('status', PeriodeAkuntansi::TERBUKA)->orderBy('tahun')->orderBy('bulan')->first();

        return $terbuka === null ? null : "Periode {$terbuka->label()} masih terbuka. Tutup dulu supaya angkanya final.";
    }

    /** @return \Closure(string): int saldo debit bersih per kode sistem; akun yang belum dipasang bernilai 0 */
    private static function bersih(Builder $baris): \Closure
    {
        $akun = PetaAkun::muat();
        $id = fn (string $kode): int => $akun->ada($kode) ? $akun->id($kode) : 0;
        $saldo = $baris
            ->whereIn('jb.akun_id', array_map($id, [PetaAkun::PENDAPATAN_KOPERASI, PetaAkun::HPP_KOPERASI, PetaAkun::BEBAN_SELISIH_PERSEDIAAN, PetaAkun::BEBAN_SELISIH_KAS, PetaAkun::BEBAN_OPERASIONAL_KOPERASI]))
            ->where(fn (Builder $q) => $q->where('jb.akun_id', '<>', $id(PetaAkun::BEBAN_SELISIH_KAS))->orWhere('j.sumber_type', 'koperasi_shift'))
            ->groupBy('jb.akun_id')->selectRaw('jb.akun_id, SUM(jb.debit) - SUM(jb.kredit) AS bersih')->pluck('bersih', 'akun_id');

        return fn (string $kode): int => (int) ($saldo[$id($kode)] ?? 0);
    }
}
