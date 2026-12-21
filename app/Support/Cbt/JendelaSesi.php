<?php

namespace App\Support\Cbt;

use App\Enums\KeadaanJadwal;
use App\Enums\StatusUjian;
use App\Models\Ujian;
use Illuminate\Support\Carbon;

/**
 * Jendela waktu sesi bergiliran (docs/referensi/cbt-an-naba.md §7.3): masuk dari `mulai` s.d. `batas_masuk`
 * (mulai + telat), berakhir pada `selesai` (mulai + telat + durasi).
 *
 * @phpstan-type Jendela array{ke: int, mulai: Carbon, batas_masuk: Carbon, selesai: Carbon}
 */
final class JendelaSesi
{
    public const MAKS = 6;

    /**
     * @param  list<string>  $mulai
     * @return list<Jendela>
     */
    public static function susun(array $mulai, int $durasi, int $telat): array
    {
        $hasil = [];

        foreach ($mulai as $i => $m) {
            $awal = Carbon::parse($m);
            $hasil[] = ['ke' => $i + 1, 'mulai' => $awal, 'batas_masuk' => $awal->copy()->addMinutes($telat), 'selesai' => $awal->copy()->addMinutes($telat + $durasi)];
        }

        return $hasil;
    }

    /** @return list<Jendela> */
    public static function untuk(Ujian $ujian): array
    {
        return self::susun($ujian->sesi_json ?? [], $ujian->durasi_menit, $ujian->batas_telat_menit);
    }

    /** @return Jendela|null */
    public static function ke(Ujian $ujian, int $ke): ?array
    {
        return self::untuk($ujian)[$ke - 1] ?? null;
    }

    /** @param  list<string>  $mulai  terurut */
    public static function periksa(array $mulai, int $durasi, int $telat): ?string
    {
        if ($mulai === [] || count($mulai) > self::MAKS) {
            return 'Jadwal butuh 1 sampai '.self::MAKS.' sesi.';
        }

        $jendela = self::susun($mulai, $durasi, $telat);

        foreach (array_slice($jendela, 1) as $i => $j) {
            if ($j['mulai']->lt($jendela[$i]['selesai'])) {
                return sprintf('Sesi %d harus mulai paling cepat %s (sesi %d + %d menit pengerjaan + %d menit batas telat).', $j['ke'], $jendela[$i]['selesai']->translatedFormat('d M Y H.i'), $i + 1, $durasi, $telat);
            }
        }

        return null;
    }

    public static function keadaan(Ujian $ujian, ?Carbon $pada = null): KeadaanJadwal
    {
        $pada ??= now();
        $jendela = self::untuk($ujian);

        return match (true) {
            $ujian->status === StatusUjian::Draft, $jendela === [] => KeadaanJadwal::Draft,
            $pada->lt($jendela[0]['mulai']) => KeadaanJadwal::Mendatang,
            $ujian->status === StatusUjian::Selesai, $pada->gte($jendela[count($jendela) - 1]['selesai']) => KeadaanJadwal::Selesai,
            default => KeadaanJadwal::Berlangsung,
        };
    }

    /**
     * Pasangan sesi pertama yang benar-benar tumpang tindih (interval setengah terbuka: berakhir tepat saat yang lain mulai = aman).
     *
     * @param  list<Jendela>  $a
     * @param  list<Jendela>  $b
     * @return array{0: Jendela, 1: Jendela}|null
     */
    public static function tumpangTindih(array $a, array $b): ?array
    {
        foreach ($a as $x) {
            foreach ($b as $y) {
                if ($x['mulai']->lt($y['selesai']) && $y['mulai']->lt($x['selesai'])) {
                    return [$x, $y];
                }
            }
        }

        return null;
    }
}
