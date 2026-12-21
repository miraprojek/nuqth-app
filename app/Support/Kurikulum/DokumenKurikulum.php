<?php

namespace App\Support\Kurikulum;

use RuntimeException;

/**
 * Pengurai dokumen "Kurikulum dan Silabus Terpadu TMI & Kurikulum Merdeka" (database/data/kurikulum-tmi.md, D-140).
 * Teks materi dibaca apa adanya (termasuk Arab); hanya tanda tebal/miring markdown yang dibuang. Gagal keras bila
 * struktur dokumen berubah, agar data yang tidak lengkap tidak diam-diam masuk.
 *
 * @phpstan-type Butir array{semester: int|null, cabang: string|null, materi: string}
 * @phpstan-type Baris array{jalur: string, tingkat: int, semester_enam: string|null, butir: list<Butir>, catatan: array<int, string>}
 * @phpstan-type Alokasi array{semester: int, tingkat: int, sumber: int|null, catatan: string|null}
 * @phpstan-type MapelTmi array{no: int, nama: string, nama_arab: string|null, bidang: string, tujuan: string|null, kitab: string|null, sks: int|null, baris: list<Baris>, pemetaan: array<int, list<Alokasi>>}
 * @phpstan-type MapelFormal array{jenjang: string, kelompok: string, nama: string, cp: list<string>}
 * @phpstan-type BidangTmi array{nama: string, sks_biasa: int, sks_intensif: int}
 */
final class DokumenKurikulum
{
    private const ROMAWI = ['I' => 1, 'II' => 2, 'III' => 3, 'IV' => 4, 'V' => 5, 'VI' => 6];

    /** Kelas biasa yang materinya diakselerasi di tiap tingkat intensif (dokumen, Bagian 1.B). */
    private const AKSELERASI = [1 => [1, 2], 3 => [3, 4], 6 => [5, 6]];

    /** Pembagian per jilid buku (bukan per kelas) yang harus dibaca sebagai tingkat. */
    private const PER_JILID = [2 => [1 => [1], 3 => [2, 3]]];

    /** Bidang studi untuk bagian C (keguruan, karakter & seni) menurut nomor mapel. */
    private const BIDANG_C = [22 => 'Al-Mahfudzot', 23 => 'Mantiq', 24 => 'At-Tarbiyah (Keguruan)', 25 => "Al-Khot al-'Aroby"];

    private string $teks;

    public function __construct(?string $path = null)
    {
        $this->teks = str_replace("\r\n", "\n", (string) file_get_contents($path ?? database_path('data/kurikulum-tmi.md')));
    }

    /** @return list<BidangTmi> 8 bidang studi beserta total SKS (Biasa & Intensif) */
    public function bidang(): array
    {
        preg_match_all('/^\| (\d) \| \*\*(.+?)\*\* \| (\d+) \| \d+% \| (\d+) \|/mu', $this->teks, $m, PREG_SET_ORDER);
        $hasil = array_map(fn (array $b): array => ['nama' => $b[2], 'sks_biasa' => (int) $b[3], 'sks_intensif' => (int) $b[4]], $m);

        return $this->pastikan($hasil, 8, 'bidang studi');
    }

    /** @return list<MapelTmi> 29 mapel kepesantrenan TMI */
    public function mapelTmi(): array
    {
        $hasil = [];
        $bagian = 'A';

        foreach (preg_split('/^(?=#{3,4} )/mu', $this->teks) ?: [] as $blok) {
            if (preg_match('/^### ([A-D])\. BIDANG STUDI/u', $blok, $m) === 1) {
                $bagian = $m[1];
            }

            if (preg_match('/^#### (\d+)\. (.+?)(?: \(([^()]*\p{Arabic}[^()]*)\))?\s*$/mu', $blok, $m) !== 1) {
                continue;
            }

            $no = (int) $m[1];
            $alokasi = preg_match('/\*\*Alokasi Kelas Intensif:\*\* (.+)$/mu', $blok, $a) === 1 ? $a[1] : '';
            $baris = $this->baris($blok);
            $hasil[] = [
                'no' => $no,
                'nama' => trim($m[2]),
                'nama_arab' => isset($m[3]) ? trim($m[3]) : null,
                'bidang' => match ($bagian) {
                    'A' => 'Bahasa Arab',
                    'B' => 'Dirasah Islamiyah',
                    'C' => self::BIDANG_C[$no] ?? throw new RuntimeException("Mapel nomor {$no} tidak punya bidang studi."),
                    default => 'Bahasa Inggris',
                },
                'tujuan' => preg_match('/\*\*Tujuan:\*\* (.+)$/mu', $blok, $t) === 1 ? self::polos($t[1]) : null,
                'kitab' => preg_match('/\*\*Kitab Pegangan:\*\* (.+)$/mu', $blok, $k) === 1 ? self::polos($k[1]) : null,
                'sks' => preg_match('/\*\*(\d+) SKS\*\*/u', $blok, $s) === 1 ? (int) $s[1] : null,
                'baris' => $baris,
                'pemetaan' => $this->pemetaan($no, $alokasi, $baris),
            ];
        }

        return $this->pastikan($hasil, 29, 'mapel TMI');
    }

    /** @return list<MapelFormal> mapel Kurikulum Merdeka SMP, SMA, dan SMK TKJ beserta CP-nya */
    public function mapelFormal(): array
    {
        $hasil = [];

        foreach (preg_split('/^(?=### [A-C]\. Jenjang )/mu', $this->teks) ?: [] as $blok) {
            if (preg_match('/^### [A-C]\. Jenjang (\w+)/u', $blok, $m) !== 1) {
                continue;
            }

            foreach (self::tabel($blok) as $sel) {
                $smp = count($sel) === 3;
                $hasil[] = [
                    'jenjang' => $m[1],
                    'kelompok' => $smp ? 'Fase D' : self::polos($sel[1]),
                    'nama' => self::polos($sel[$smp ? 1 : 2]),
                    'cp' => self::pecah(self::polos($sel[$smp ? 2 : 3])),
                ];
            }
        }

        return $this->pastikan($hasil, 29, 'mapel Kurikulum Merdeka');
    }

    /** @return list<Baris> */
    private function baris(string $blok): array
    {
        $hasil = [];

        foreach (self::tabel($blok) as $sel) {
            $kunci = self::polos($sel[0]);
            $cabang = count($sel) === 4 ? self::polos($sel[1]) : null;
            $romawi = preg_match('/^(VI|IV|V|III|II|I)\b/u', $kunci, $m) === 1;
            $butir = $catatan = [];

            foreach ([1 => $sel[count($sel) - 2], 2 => $sel[count($sel) - 1]] as $semester => $isi) {
                // Catatan penyusun dokumen "*(…)*" bukan materi.
                if (preg_match('/\*\(([^*]+)\)\*/u', $isi, $c) === 1) {
                    $catatan[$semester] = $c[1];
                    $isi = str_replace($c[0], '', $isi);
                }

                array_push($butir, ...$this->butir($isi, $semester, $cabang));
            }

            $hasil[] = [
                'jalur' => $romawi ? 'biasa' : 'intensif',
                'tingkat' => $romawi ? self::ROMAWI[$m[1]] : (int) $kunci,
                'semester_enam' => preg_match('/6 Int \(Sem ([12](?:–2)?)\)/u', $kunci, $e) === 1 ? $e[1] : null,
                'butir' => $butir,
                'catatan' => $catatan,
            ];
        }

        return $hasil;
    }

    /**
     * Satu sel tabel → butir materi. Sub-judul tebal "**Psikologi Pendidikan:**" menjadi cabang ilmu.
     *
     * @return list<Butir>
     */
    private function butir(string $isi, int $semester, ?string $cabang): array
    {
        $isi = (string) preg_replace('/\*\*Materi Padat[^*]*\*\*/u', '', $isi);
        $hasil = [];

        foreach (preg_split('/(?=\*\*[^*]+:\*\*)/u', $isi) ?: [] as $potongan) {
            $sub = $cabang;

            if (preg_match('/^\*\*([^*]+):\*\*/u', $potongan, $m) === 1) {
                $sub = $m[1];
                $potongan = substr($potongan, strlen($m[0]));
            }

            foreach (self::pecah(self::polos($potongan)) as $materi) {
                $hasil[] = ['semester' => $semester, 'cabang' => $sub, 'materi' => $materi];
            }
        }

        return $hasil;
    }

    /**
     * Pecah pada koma (Latin/Arab) di luar kurung menjadi butir materi.
     *
     * @return list<string>
     */
    public static function pecah(string $teks): array
    {
        $potongan = [];
        $kini = '';
        $dalam = 0;

        foreach (preg_split('//u', (string) preg_replace('/\.\s+(?=Hafalan)/u', ', ', $teks), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $huruf) {
            $dalam += match ($huruf) {
                '(' => 1, ')' => -1, default => 0,
            };

            if ($dalam <= 0 && in_array($huruf, [',', '،'], true)) {
                $potongan[] = [trim($kini), $huruf];
                $kini = '';

                continue;
            }

            $kini .= $huruf;
        }

        $potongan[] = [trim($kini), ''];
        $hasil = [];
        $pemisah = '';

        foreach ($potongan as [$isi, $berikut]) {
            if ($isi === '') {
                continue;
            }

            // Angka lepas ("Type 1, 2, 3") dan rangkaian kata kerja ("menyimak, membaca, dan menulis …") satu butir.
            $lanjutan = preg_match('/^(?:\d+$|hingga |(?:dan )?(?:me[mn]|ber)\p{Ll}+(?: \(|$)|dan me[mn])/u', $isi) === 1;

            if ($lanjutan && $hasil !== []) {
                $hasil[count($hasil) - 1] .= "{$pemisah} {$isi}";
            } else {
                $hasil[] = (string) preg_replace('/^(?:dan|serta) /u', '', $isi);
            }

            $pemisah = $berikut;
        }

        return array_map(fn (string $b): string => rtrim($b, " .\n"), $hasil);
    }

    /**
     * Baris "Alokasi Kelas Intensif" + label tabel → silabus sumber per semester untuk 1 Int, 3 Int, dan 6 Int.
     *
     * - 1 Int ← Kelas I–II, 3 Int ← Kelas III–IV (dipersempit bila alokasi menyebut kelasnya), semester yang sama.
     * - 6 Int Sem 1 ← seluruh Kelas V, Sem 2 ← seluruh Kelas VI. Tanpa baris Kelas VI, Sem 2 memakai Kelas V
     *   (pengembangan/review), kecuali alokasinya memang hanya satu semester.
     *
     * @param  list<Baris>  $baris
     * @return array<int, list<Alokasi>>
     */
    private function pemetaan(int $no, string $alokasi, array $baris): array
    {
        $biasa = $khusus = [];

        foreach ($baris as $b) {
            $b['jalur'] === 'biasa' ? $biasa[$b['tingkat']] = $b : $khusus[$b['tingkat']] = $b;
        }

        // Alokasi dipecah per tingkat: "1 Int (…), 3 Int (…), 6 Int (Sem 1: …, Sem 2: …)".
        preg_match_all('/([136]) Int \*{0,2}(\((?:[^()]|\([^()]*\))*\))?/u', $alokasi, $m, PREG_SET_ORDER);
        $hasil = [];

        foreach ($m as $satu) {
            $tingkat = (int) $satu[1];
            $isi = $satu[2] ?? '';

            if (isset($khusus[$tingkat])) {
                continue; // punya silabus sendiri (mis. Al-Faroidh 3 Int)
            }

            $hasil[$tingkat] = $tingkat === 6 ? $this->enamIntensif($isi, $biasa) : $this->akselerasi($no, $tingkat, $isi, $biasa);
        }

        return array_filter($hasil);
    }

    /**
     * @param  array<int, Baris>  $biasa
     * @return list<Alokasi>
     */
    private function akselerasi(int $no, int $tingkat, string $isi, array $biasa): array
    {
        $kelas = self::PER_JILID[$no][$tingkat] ?? (self::kelasDisebut($isi) ?: self::AKSELERASI[$tingkat]);
        $hasil = [];

        foreach ([1, 2] as $semester) {
            foreach ($kelas as $k) {
                if (isset($biasa[$k])) {
                    $hasil[] = ['semester' => $semester, 'tingkat' => $k, 'sumber' => $semester, 'catatan' => $biasa[$k]['catatan'][$semester] ?? null];
                }
            }
        }

        return $hasil;
    }

    /**
     * @param  array<int, Baris>  $biasa
     * @return list<Alokasi>
     */
    private function enamIntensif(string $isi, array $biasa): array
    {
        // "V / 6 Int (Sem 1–2)": Kelas V dibagi menurut semesternya, Sem 2 adalah lanjutan/review.
        if (($biasa[5]['semester_enam'] ?? null) === '1–2') {
            return [
                ['semester' => 1, 'tingkat' => 5, 'sumber' => 1, 'catatan' => null],
                ['semester' => 2, 'tingkat' => 5, 'sumber' => 2, 'catatan' => 'Lanjutan & review Kelas V'],
            ];
        }

        $hanya = preg_match('/^\(Semester ([12])\)/u', $isi, $m) === 1 ? (int) $m[1] : null;
        $hasil = [];

        foreach ([1 => 5, 2 => isset($biasa[6]) ? 6 : 5] as $semester => $kelas) {
            if (isset($biasa[$kelas]) && ($hanya === null || $hanya === $semester)) {
                $hasil[] = ['semester' => $semester, 'tingkat' => $kelas, 'sumber' => null, 'catatan' => $semester === 2 && $kelas === 5 ? 'Pengembangan / aplikasi materi Kelas V' : null];
            }
        }

        return $hasil;
    }

    /** @return list<int> "Kelas II–III" / "Kelas III Int / IV" / "Class IV" → tingkat */
    private static function kelasDisebut(string $isi): array
    {
        if (preg_match('/(?:Kelas|Class) ([IV]+)(?:(?:–| Int \/ )([IV]+))?/u', $isi, $m) !== 1 || ! isset(self::ROMAWI[$m[1]])) {
            return [];
        }

        return range(self::ROMAWI[$m[1]], self::ROMAWI[$m[2] ?? $m[1]] ?? self::ROMAWI[$m[1]]);
    }

    /** @return list<list<string>> isi tabel markdown tanpa kepala & garis pemisah */
    private static function tabel(string $blok): array
    {
        $baris = array_values(array_filter(explode("\n", $blok), fn (string $b): bool => str_starts_with($b, '|')));

        return array_map(
            fn (string $b): array => array_map(trim(...), explode('|', trim(trim($b), '|'))),
            array_slice($baris, 2),
        );
    }

    private static function polos(string $teks): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', str_replace('*', '', $teks)));
    }

    /**
     * @template T
     *
     * @param  list<T>  $hasil
     * @return list<T>
     */
    private function pastikan(array $hasil, int $jumlah, string $apa): array
    {
        if (count($hasil) !== $jumlah) {
            throw new RuntimeException("Dokumen kurikulum harus memuat {$jumlah} {$apa}, terbaca ".count($hasil).'.');
        }

        return $hasil;
    }
}
