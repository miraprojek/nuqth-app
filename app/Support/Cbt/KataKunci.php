<?php

namespace App\Support\Cbt;

/**
 * Kata kunci esai: `sabar|kesabaran=2; empati` (pisah `;`/baris baru, sinonim `|`, bobot `=n`, bawaan 1),
 * dan saran skor offline dari kata kunci yang ditemukan (docs/referensi/cbt-an-naba.md §9.1).
 *
 * @phpstan-type Kunci array{k: list<string>, b: float}
 */
final class KataKunci
{
    /** @return list<Kunci> */
    public static function urai(?string $teks): array
    {
        $hasil = [];

        foreach (preg_split('/[;\r\n]+/u', (string) $teks) ?: [] as $bagian) {
            $bobot = 1.0;

            if (preg_match('/^(.*)=\s*(\d+(?:[.,]\d+)?)\s*$/u', $bagian, $m) === 1) {
                [$bagian, $bobot] = [$m[1], (float) str_replace(',', '.', $m[2])];
            }

            $kata = array_values(array_filter(array_map(trim(...), explode('|', $bagian)), fn (string $k): bool => self::normal($k) !== ''));

            if ($kata !== [] && $bobot > 0) {
                $hasil[] = ['k' => $kata, 'b' => $bobot];
            }
        }

        return $hasil;
    }

    /** @param  list<Kunci>  $kunci */
    public static function tulis(array $kunci): string
    {
        return implode('; ', array_map(fn (array $k): string => implode('|', $k['k']).((float) $k['b'] === 1.0 ? '' : '='.rtrim(rtrim(number_format((float) $k['b'], 2, '.', ''), '0'), '.')), $kunci));
    }

    /** Huruf kecil tanpa tanda baca; Arab tanpa harakat & tatweel, variasi alif/ta marbutah/alif maqsurah diseragamkan. */
    public static function normal(string $teks): string
    {
        $teks = mb_strtolower(\Normalizer::normalize($teks, \Normalizer::FORM_KC) ?: $teks);
        $teks = (string) preg_replace('/[\x{0610}-\x{061A}\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06ED}\x{0640}\x{200B}-\x{200F}]/u', '', $teks);
        $teks = strtr($teks, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ة' => 'ه', 'ى' => 'ي']);

        return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $teks));
    }

    /**
     * @param  list<Kunci>  $kunci
     * @return array{skor: float, alasan: string}|null null bila soal tidak punya kata kunci
     */
    public static function saran(string $jawaban, array $kunci, float $maks): ?array
    {
        $total = array_sum(array_column($kunci, 'b'));

        if ($total <= 0) {
            return null;
        }

        $teks = ' '.self::normal($jawaban).' ';
        [$ada, $hilang, $dapat] = [[], [], 0.0];

        foreach ($kunci as $k) {
            $cocok = array_filter($k['k'], fn (string $kata): bool => str_contains($teks, ' '.self::normal($kata).' ')) !== [];
            $dapat += $cocok ? $k['b'] : 0;
            $cocok ? $ada[] = $k['k'][0] : $hilang[] = $k['k'][0];
        }

        return [
            'skor' => round($dapat / $total * $maks, 2),
            'alasan' => mb_substr('Ditemukan: '.($ada === [] ? '—' : implode(', ', $ada)).'. Belum ada: '.($hilang === [] ? '—' : implode(', ', $hilang)).'.', 0, 500),
        ];
    }
}
