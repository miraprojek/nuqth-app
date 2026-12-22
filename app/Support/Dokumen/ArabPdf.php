<?php

namespace App\Support\Dokumen;

use Illuminate\Support\HtmlString;

/**
 * Teks Arab untuk PDF dompdf (D-057). dompdf tidak punya pembentuk huruf (shaping) maupun algoritma
 * bidi, sehingga teks Arab ditulis apa adanya akan tampil terpisah-pisah dan terbalik. Kelas ini:
 *
 * 1. memilih bentuk sambung (terpisah/awal/tengah/akhir) dari Arabic Presentation Forms-B, termasuk
 *    ligatur lam-alif; harakat transparan terhadap penyambungan;
 * 2. menyusun urutan visual kiri→kanan: kata dan huruf dibalik (harakat ikut dibalik sehingga mendahului
 *    hurufnya — dompdf menggambar glif lebar-0 ke kanan pena), angka & teks Latin tetap kiri→kanan;
 * 3. memecah baris lebih dulu (logis) bila diberi batas karakter, karena teks yang sudah dibalik
 *    tidak boleh dibungkus otomatis oleh dompdf.
 *
 * Untuk mesin PDF berbasis peramban (Browsershot) set `nuqth.pdf.bentuk_arab` = false: teks dikirim mentah
 * dengan dir="rtl" lang="ar" dan peramban yang membentuknya.
 */
final class ArabPdf
{
    /** kode => [terpisah, akhir, awal, tengah]; null = bentuk tidak ada (huruf tidak menyambung ke kiri). */
    private const BENTUK = [
        0x0621 => [0xFE80, null, null, null],
        0x0622 => [0xFE81, 0xFE82, null, null],
        0x0623 => [0xFE83, 0xFE84, null, null],
        0x0624 => [0xFE85, 0xFE86, null, null],
        0x0625 => [0xFE87, 0xFE88, null, null],
        0x0626 => [0xFE89, 0xFE8A, 0xFE8B, 0xFE8C],
        0x0627 => [0xFE8D, 0xFE8E, null, null],
        0x0628 => [0xFE8F, 0xFE90, 0xFE91, 0xFE92],
        0x0629 => [0xFE93, 0xFE94, null, null],
        0x062A => [0xFE95, 0xFE96, 0xFE97, 0xFE98],
        0x062B => [0xFE99, 0xFE9A, 0xFE9B, 0xFE9C],
        0x062C => [0xFE9D, 0xFE9E, 0xFE9F, 0xFEA0],
        0x062D => [0xFEA1, 0xFEA2, 0xFEA3, 0xFEA4],
        0x062E => [0xFEA5, 0xFEA6, 0xFEA7, 0xFEA8],
        0x062F => [0xFEA9, 0xFEAA, null, null],
        0x0630 => [0xFEAB, 0xFEAC, null, null],
        0x0631 => [0xFEAD, 0xFEAE, null, null],
        0x0632 => [0xFEAF, 0xFEB0, null, null],
        0x0633 => [0xFEB1, 0xFEB2, 0xFEB3, 0xFEB4],
        0x0634 => [0xFEB5, 0xFEB6, 0xFEB7, 0xFEB8],
        0x0635 => [0xFEB9, 0xFEBA, 0xFEBB, 0xFEBC],
        0x0636 => [0xFEBD, 0xFEBE, 0xFEBF, 0xFEC0],
        0x0637 => [0xFEC1, 0xFEC2, 0xFEC3, 0xFEC4],
        0x0638 => [0xFEC5, 0xFEC6, 0xFEC7, 0xFEC8],
        0x0639 => [0xFEC9, 0xFECA, 0xFECB, 0xFECC],
        0x063A => [0xFECD, 0xFECE, 0xFECF, 0xFED0],
        0x0641 => [0xFED1, 0xFED2, 0xFED3, 0xFED4],
        0x0642 => [0xFED5, 0xFED6, 0xFED7, 0xFED8],
        0x0643 => [0xFED9, 0xFEDA, 0xFEDB, 0xFEDC],
        0x0644 => [0xFEDD, 0xFEDE, 0xFEDF, 0xFEE0],
        0x0645 => [0xFEE1, 0xFEE2, 0xFEE3, 0xFEE4],
        0x0646 => [0xFEE5, 0xFEE6, 0xFEE7, 0xFEE8],
        0x0647 => [0xFEE9, 0xFEEA, 0xFEEB, 0xFEEC],
        0x0648 => [0xFEED, 0xFEEE, null, null],
        0x0649 => [0xFEEF, 0xFEF0, 0xFBE8, 0xFBE9],
        0x064A => [0xFEF1, 0xFEF2, 0xFEF3, 0xFEF4],
        0x0671 => [0xFB50, 0xFB51, null, null],
    ];

    /** Lam + alif → [terpisah, akhir]. */
    private const LAM_ALIF = [
        0x0622 => [0xFEF5, 0xFEF6],
        0x0623 => [0xFEF7, 0xFEF8],
        0x0625 => [0xFEF9, 0xFEFA],
        0x0627 => [0xFEFB, 0xFEFC],
    ];

    private const CERMIN = ['(' => ')', ')' => '(', '[' => ']', ']' => '[', '{' => '}', '}' => '{', '«' => '»', '»' => '«', '<' => '>', '>' => '<'];

    /** HTML siap pakai di template PDF: satu baris, atau beberapa baris bila $maks > 0. */
    public static function tampil(?string $teks, int $maks = 0): HtmlString
    {
        $teks = trim((string) $teks);

        if ($teks === '') {
            return new HtmlString('');
        }

        if (! config('nuqth.pdf.bentuk_arab', true)) {
            return new HtmlString('<span dir="rtl" lang="ar" class="ar">'.e($teks).'</span>');
        }

        $baris = array_map(fn (string $b): string => e(self::visual($b)), self::pecah($teks, $maks));

        return new HtmlString('<span lang="ar" class="ar">'.implode('<br>', $baris).'</span>');
    }

    /**
     * Pecah baris secara logis (sebelum dibalik) per kata.
     *
     * @return list<string>
     */
    public static function pecah(string $teks, int $maks): array
    {
        $hasil = [];

        foreach (preg_split('/\R/u', $teks) ?: [] as $paragraf) {
            if ($maks <= 0 || mb_strlen($paragraf) <= $maks) {
                $hasil[] = $paragraf;

                continue;
            }

            $baris = '';

            foreach (preg_split('/\s+/u', trim($paragraf)) ?: [] as $kata) {
                if ($baris !== '' && mb_strlen($baris.' '.$kata) > $maks) {
                    $hasil[] = $baris;
                    $baris = $kata;
                } else {
                    $baris = $baris === '' ? $kata : $baris.' '.$kata;
                }
            }

            $hasil[] = $baris;
        }

        return $hasil;
    }

    /** Satu baris logis → urutan visual kiri→kanan dengan bentuk sambung. */
    public static function visual(string $baris): string
    {
        $bentuk = self::bentuk($baris);

        // Token: rangkaian LTR (Latin/angka) vs selainnya; spasi pemisah dipertahankan.
        preg_match_all('/[A-Za-z0-9\x{0660}-\x{0669}\x{06F0}-\x{06F9}]+(?:[.,:\/\-\x{066B}\x{066C}][A-Za-z0-9\x{0660}-\x{0669}\x{06F0}-\x{06F9}]+)*|\s+|[^\sA-Za-z0-9\x{0660}-\x{0669}\x{06F0}-\x{06F9}]+/u', $bentuk, $m);
        $token = $m[0];

        // Gabungkan rangkaian LTR yang hanya dipisah spasi (mis. "2026 / 2027") agar urutannya tetap.
        $kelompok = [];

        foreach ($token as $t) {
            $ltr = preg_match('/^[A-Za-z0-9\x{0660}-\x{0669}\x{06F0}-\x{06F9}]/u', $t) === 1;
            $akhir = count($kelompok) - 1;

            if ($ltr && $akhir >= 1 && $kelompok[$akhir]['spasi'] && $kelompok[$akhir - 1]['ltr']) {
                $kelompok[$akhir - 1]['teks'] .= $kelompok[$akhir]['teks'].$t;
                array_pop($kelompok);

                continue;
            }

            $kelompok[] = ['teks' => $t, 'ltr' => $ltr, 'spasi' => trim($t) === ''];
        }

        $keluar = '';

        foreach (array_reverse($kelompok) as $k) {
            $keluar .= $k['ltr'] || $k['spasi'] ? $k['teks'] : self::balikKluster($k['teks']);
        }

        return $keluar;
    }

    /** Pilih bentuk presentasi (urutan logis tetap). */
    public static function bentuk(string $teks): string
    {
        $kode = self::kodeTitik($teks);
        $n = count($kode);
        $keluar = [];

        for ($i = 0; $i < $n; $i++) {
            $c = $kode[$i];

            if (! isset(self::BENTUK[$c])) {
                $keluar[] = $c;

                continue;
            }

            $sebelum = self::tetangga($kode, $i, -1);
            $sesudah = self::tetangga($kode, $i, 1);
            $sambungKanan = $sebelum !== null && self::menyambungKeKiri($kode[$sebelum]);

            // Ligatur lam-alif.
            if ($c === 0x0644 && $sesudah !== null && isset(self::LAM_ALIF[$kode[$sesudah]])) {
                $keluar[] = self::LAM_ALIF[$kode[$sesudah]][$sambungKanan ? 1 : 0];

                // Salin harakat di antara lam dan alif, lalu lompati alifnya.
                for ($j = $i + 1; $j < $sesudah; $j++) {
                    $keluar[] = $kode[$j];
                }

                $i = $sesudah;

                continue;
            }

            [$sendiri, $akhir, $awal, $tengah] = self::BENTUK[$c];
            $sambungKiri = $awal !== null && $sesudah !== null && isset(self::BENTUK[$kode[$sesudah]]) && self::BENTUK[$kode[$sesudah]][1] !== null;

            $keluar[] = match (true) {
                $sambungKanan && $sambungKiri => $tengah,
                $sambungKanan => $akhir ?? $sendiri,
                $sambungKiri => $awal,
                default => $sendiri,
            };
        }

        return implode('', array_map(fn (?int $c): string => mb_chr((int) $c, 'UTF-8'), $keluar));
    }

    private static function balikKluster(string $teks): string
    {
        // Dibalik per titik kode: harakat (lebar 0) harus mendahului hurufnya di aliran visual kiri→kanan,
        // karena dompdf menggambarnya mulai dari posisi pena ke kanan (diperiksa visual, D-057).
        $kluster = array_reverse(mb_str_split($teks, 1, 'UTF-8'));

        return implode('', array_map(fn (string $k): string => self::CERMIN[$k] ?? $k, $kluster));
    }

    /**
     * Indeks huruf tetangga terdekat yang bukan harakat (transparan), atau null.
     *
     * @param  list<int>  $kode
     */
    private static function tetangga(array $kode, int $i, int $arah): ?int
    {
        for ($j = $i + $arah; $j >= 0 && $j < count($kode); $j += $arah) {
            if (self::transparan($kode[$j])) {
                continue;
            }

            return isset(self::BENTUK[$kode[$j]]) || $kode[$j] === 0x0640 ? $j : null;
        }

        return null;
    }

    private static function menyambungKeKiri(int $c): bool
    {
        return $c === 0x0640 || (isset(self::BENTUK[$c]) && self::BENTUK[$c][2] !== null);
    }

    private static function transparan(int $c): bool
    {
        return ($c >= 0x064B && $c <= 0x065F) || $c === 0x0670 || ($c >= 0x06D6 && $c <= 0x06ED);
    }

    /** @return list<int> */
    private static function kodeTitik(string $teks): array
    {
        return array_map(fn (string $ch): int => (int) mb_ord($ch, 'UTF-8'), mb_str_split($teks, 1, 'UTF-8'));
    }

    /** Angka Latin → angka Arab-Hindi (٠١٢…) untuk rapor berbahasa Arab bila diaktifkan. */
    public static function angkaArab(string $angka): string
    {
        return strtr($angka, ['0' => '٠', '1' => '١', '2' => '٢', '3' => '٣', '4' => '٤', '5' => '٥', '6' => '٦', '7' => '٧', '8' => '٨', '9' => '٩', '.' => '٫']);
    }
}
