<?php

namespace App\Support\Notifikasi;

/** Isi templat notifikasi: {kunci} → nilai; {pondok} otomatis; penanda tanpa nilai dikosongkan. */
final class Templat
{
    /** @param  array<string, scalar|null>  $data */
    public static function render(string $templat, array $data): string
    {
        $ganti = ['{pondok}' => (string) pengaturan('pondok.nama', config('app.name'))];

        foreach ($data as $kunci => $nilai) {
            $ganti['{'.$kunci.'}'] = is_bool($nilai) ? ($nilai ? 'ya' : 'tidak') : (string) $nilai;
        }

        $hasil = strtr($templat, $ganti);

        return trim((string) preg_replace(['/\{[a-z_]+\}/', '/[ \t]+\n/', '/ {2,}/'], ['', "\n", ' '], $hasil));
    }
}
