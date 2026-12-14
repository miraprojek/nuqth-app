<?php

namespace App\Support\Pembinaan;

/**
 * Butir survei rasa aman Program Pondok Aman & Nyaman (BSAN). Skala 1–4 (1 = sangat tidak setuju,
 * 4 = sangat setuju); semua pernyataan berarah positif sehingga skor tinggi = makin aman.
 */
final class SurveiRasaAman
{
    /** @var array<string, string> */
    public const BUTIR = [
        'kamar' => 'Saya merasa aman dan nyaman di kamar asrama.',
        'kelas' => 'Saya merasa aman di kelas dan saat belajar.',
        'teman' => 'Teman-teman memperlakukan saya dengan baik.',
        'senior' => 'Kakak kelas/senior tidak menekan atau memalak saya.',
        'ejekan' => 'Saya jarang atau tidak pernah diejek/dihina.',
        'fisik' => 'Saya tidak pernah dipukul, didorong, atau disakiti secara fisik.',
        'daring' => 'Saya tidak pernah dirundung lewat media sosial/pesan.',
        'ustadz' => 'Saya percaya ustadz/musyrif akan menolong bila saya melapor.',
        'cerita' => 'Ada orang dewasa di pondok yang bisa saya ajak bercerita.',
        'betah' => 'Secara umum saya betah tinggal di pondok.',
    ];

    public const SKALA = [1 => 'Sangat tidak setuju', 2 => 'Tidak setuju', 3 => 'Setuju', 4 => 'Sangat setuju'];

    /**
     * @param  array<string, int>  $jawaban
     * @return array{skor: int, merasa_tidak_aman: bool}
     */
    public static function nilai(array $jawaban): array
    {
        $n = count(self::BUTIR);
        $total = 0;
        $rendah = false;

        foreach (array_keys(self::BUTIR) as $k) {
            $v = max(1, min(4, (int) ($jawaban[$k] ?? 1)));
            $total += $v;
            $rendah = $rendah || $v === 1;
        }

        $skor = (int) round(($total - $n) * 100 / (3 * $n));

        return ['skor' => $skor, 'merasa_tidak_aman' => $rendah || $skor < 50];
    }

    public static function lampu(float $skor): string
    {
        return match (true) {
            $skor >= 75 => 'ok',
            $skor >= 50 => 'warn',
            default => 'danger',
        };
    }
}
