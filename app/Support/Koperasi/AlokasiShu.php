<?php

namespace App\Support\Koperasi;

use App\Accounting\PetaAkun;

/** Pembagian SHU ke empat pos dalam basis poin (D-214). Murni: tiap pos dibulatkan ke bawah, sisa rupiahnya selalu disebut dan masuk Cadangan Usaha. */
final class AlokasiShu
{
    public const PENUH = 10_000;

    /** @var array<string, array{nama: string, akun: string, bp: int}> */
    public const POS = [
        'cadangan' => ['nama' => 'Cadangan usaha koperasi', 'akun' => PetaAkun::SHU_CADANGAN, 'bp' => 4_000],
        'pengembangan' => ['nama' => 'Pengembangan pondok', 'akun' => PetaAkun::SHU_PENGEMBANGAN, 'bp' => 3_000],
        'insentif' => ['nama' => 'Insentif asatidz dan pegawai', 'akun' => PetaAkun::SHU_INSENTIF, 'bp' => 2_000],
        'sosial' => ['nama' => 'Dana sosial santri', 'akun' => PetaAkun::SHU_SOSIAL, 'bp' => 1_000],
    ];

    /**
     * @param  array<string, int>  $bp  basis poin per kunci POS
     * @return array{pos: array<string, array{bp: int, nominal: int}>, sisa: int}
     */
    public static function hitung(int $shu, array $bp): array
    {
        if ($shu < 0 || array_diff_key(self::POS, $bp) !== [] || array_diff_key($bp, self::POS) !== [] || min($bp) < 0 || array_sum($bp) !== self::PENUH) {
            throw new \InvalidArgumentException('Alokasi SHU harus memuat keempat pos dan berjumlah tepat 100%.');
        }

        $pos = [];

        foreach (array_keys(self::POS) as $k) {
            $pos[$k] = ['bp' => $bp[$k], 'nominal' => intdiv($shu * $bp[$k], self::PENUH)];
        }

        return ['pos' => $pos, 'sisa' => $shu - array_sum(array_column($pos, 'nominal'))];
    }

    /** @return array<string, int> */
    public static function bawaan(): array
    {
        return array_map(fn (array $p): int => $p['bp'], self::POS);
    }

    public static function persen(int $bp): string
    {
        return rtrim(rtrim(number_format($bp / 100, 2, ',', '.'), '0'), ',').'%';
    }
}
