<?php

namespace App\Support\Ujian;

/**
 * Pembagian tugas ujian yang merata (Tahap 12C-2, D-159): per tanggal, tugas dengan calon layak paling sedikit diisi
 * lebih dulu; calon yang hari itu sudah bertugas (mengawas/menguji/tugas lain) dilewati kecuali tugas boleh dirangkap;
 * dipilih yang jumlah hari-tugasnya paling kecil. Isian manual (`tetap`) dihormati dan ikut dihitung beban.
 */
final class PembagiTugas
{
    /**
     * @param  list<array{tugas: int, tanggal: string, butuh: int, jk: string|null, rangkap: bool, tetap: list<int>}>  $kebutuhan
     * @param  array<int, string|null>  $calon  pegawai_id → jk
     * @param  array<string, list<int>>  $sibuk  tanggal → pegawai yang sudah bertugas ujian hari itu
     * @return list<array{tugas: int, tanggal: string, pegawai_id: int}>
     */
    public static function bagi(array $kebutuhan, array $calon, array $sibuk = []): array
    {
        $beban = array_fill_keys(array_keys($calon), 0);
        $hasil = [];

        foreach ($kebutuhan as $k) {
            foreach ($k['tetap'] as $id) {
                $beban[$id] = ($beban[$id] ?? 0) + 1;
                $sibuk[$k['tanggal']][] = $id;
            }
        }

        $layak = fn (array $k, int $id, ?string $jk, array $sibuk): bool => ($k['jk'] === null || $jk === $k['jk'])
            && ! in_array($id, $k['tetap'], true) && ($k['rangkap'] || ! in_array($id, $sibuk[$k['tanggal']] ?? [], true));

        usort($kebutuhan, fn (array $a, array $b): int => [$a['tanggal'], self::jumlahLayak($a, $calon, $sibuk, $layak), $a['tugas']]
            <=> [$b['tanggal'], self::jumlahLayak($b, $calon, $sibuk, $layak), $b['tugas']]);

        foreach ($kebutuhan as $k) {
            $dipilih = [];

            for ($n = count($k['tetap']); $n < $k['butuh']; $n++) {
                $pilih = null;

                foreach ($calon as $id => $jk) {
                    if (in_array($id, $dipilih, true) || ! $layak($k, $id, $jk, $sibuk)) {
                        continue;
                    }

                    if ($pilih === null || [$beban[$id], $id] < [$beban[$pilih], $pilih]) {
                        $pilih = $id;
                    }
                }

                if ($pilih === null) {
                    break;
                }

                $dipilih[] = $pilih;
                $beban[$pilih]++;
                $sibuk[$k['tanggal']][] = $pilih;
                $hasil[] = ['tugas' => $k['tugas'], 'tanggal' => $k['tanggal'], 'pegawai_id' => $pilih];
            }
        }

        return $hasil;
    }

    /**
     * @param  array{tugas: int, tanggal: string, butuh: int, jk: string|null, rangkap: bool, tetap: list<int>}  $k
     * @param  array<int, string|null>  $calon
     * @param  array<string, list<int>>  $sibuk
     */
    private static function jumlahLayak(array $k, array $calon, array $sibuk, \Closure $layak): int
    {
        return count(array_filter($calon, fn (?string $jk, int $id): bool => $layak($k, $id, $jk, $sibuk), ARRAY_FILTER_USE_BOTH));
    }
}
