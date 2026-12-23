<?php

namespace App\Support\Cbt;

use App\Enums\JenisSoal;
use App\Support\Ekspor\SelAman;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Common\Exception\OpenSpoutException;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;

/** Template & pembacaan impor soal Excel (docs/referensi/cbt-an-naba.md §13.1). */
final class BerkasSoal
{
    public const KOLOM = ['tipe', 'pertanyaan', 'opsi_a', 'opsi_b', 'opsi_c', 'opsi_d', 'opsi_e', 'opsi_f', 'kunci', 'kata_kunci', 'bobot', 'level', 'mode_skor', 'pembahasan'];

    public const MAKS_BARIS = 500;

    private const TIPE = [
        'pg' => JenisSoal::Pg, 'pilihanganda' => JenisSoal::Pg,
        'pgk' => JenisSoal::PgKompleks, 'pgkompleks' => JenisSoal::PgKompleks, 'pilihangandakompleks' => JenisSoal::PgKompleks,
        'bs' => JenisSoal::Bs, 'benarsalah' => JenisSoal::Bs,
        'jodoh' => JenisSoal::Menjodohkan, 'menjodohkan' => JenisSoal::Menjodohkan,
        'esai' => JenisSoal::Esai, 'essay' => JenisSoal::Esai, 'essai' => JenisSoal::Esai, 'uraian' => JenisSoal::Esai,
    ];

    public static function tulisTemplate(string $path): void
    {
        $judul = (new Style)->withFontBold(true)->withBackgroundColor('D1FAE5');
        $teks = (new Style)->withFormat('@')->withShouldWrapText(true);
        $contoh = [
            ['PG', 'Ibu kota Indonesia yang ditetapkan dalam UU No. 3 Tahun 2022 adalah …', 'Jakarta', 'Nusantara', 'Surabaya', 'Medan', '', '', 'B', '', '1', 'C1', '', ''],
            ['PGK', 'مَا هِيَ أَرْكَانُ الْإِسْلَامِ؟', 'الصَّلَاةُ', 'الْجِهَادُ', 'الصَّوْمُ', 'السَّفَرُ', '', '', 'A,C', '', '2', 'C2', 'PARSIAL', ''],
            ['BS', 'Tentukan benar atau salah.', 'Wudu membatalkan puasa.', 'Tayamum memakai debu suci.', '', '', '', '', 'S,B', '', '2', 'C2', 'PARSIAL', ''],
            ['JODOH', 'Pasangkan kata berikut.', 'كِتَابٌ = buku', 'قَلَمٌ = pena', '= meja', '', '', '', '', '', '2', 'C1', 'PARSIAL', 'Baris tanpa premis menjadi pengecoh.'],
            ['ESAI', 'Jelaskan hikmah puasa.', '', '', '', '', '', '', 'Menyebut takwa dan latihan sabar.', 'takwa|taqwa=2; sabar|kesabaran', '5', 'C4', '', ''],
        ];

        $writer = new Writer;
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Soal');
        $writer->addRow(Row::fromValuesWithStyle(self::KOLOM, $judul));

        foreach ($contoh as $baris) {
            $writer->addRow(Row::fromValuesWithStyle(SelAman::baris($baris), $teks));
        }

        $writer->addNewSheetAndMakeItCurrent()->setName('Petunjuk');

        foreach ([
            ['Kolom', 'Isi'],
            ['tipe', 'PG, PGK, BS, JODOH, atau ESAI'],
            ['opsi_a … opsi_f', 'PG/PGK: teks opsi. BS: pernyataan. JODOH: premis = jawaban; kosongkan premis untuk jawaban pengecoh.'],
            ['kunci', 'PG: C. PGK: A,D. BS: B,S,B menurut urutan pernyataan. JODOH: kosong. ESAI: rubrik.'],
            ['kata_kunci', 'Khusus ESAI: sabar|kesabaran=2; empati (sinonim |, bobot =, pemisah ;)'],
            ['bobot', 'Lebih dari 0 sampai 100. Kosong: 1, atau 5 untuk ESAI.'],
            ['level / mode_skor', 'C1–C6 / PARSIAL atau MUTLAK'],
            ['Catatan', 'Hapus baris contoh sebelum mengunggah. Satu baris salah berarti tidak ada soal yang disimpan. Maksimal '.self::MAKS_BARIS.' soal.'],
        ] as $i => $baris) {
            $writer->addRow($i === 0 ? Row::fromValuesWithStyle($baris, $judul) : Row::fromValues($baris));
        }

        $writer->close();
    }

    /**
     * @return list<array<string, string|int>> tiap baris punya kunci `_baris` (nomor baris Excel)
     *
     * @throws ValidationException
     */
    public static function baca(string $path, string $namaAsli): array
    {
        if (mb_strtolower(pathinfo($namaAsli, PATHINFO_EXTENSION)) !== 'xlsx') {
            throw ValidationException::withMessages(['berkas' => 'Berkas harus .xlsx.']);
        }

        [$indeks, $hasil] = [null, []];
        $reader = new Reader;

        try {
            $reader->open($path);

            foreach ($reader->getSheetIterator() as $lembar) {
                foreach ($lembar->getRowIterator() as $nomor => $row) {
                    $sel = array_map(fn (mixed $v): string => self::teks($v), $row->toArray());

                    if ($indeks === null) {
                        $indeks = array_intersect(array_map(fn (string $j): string => str_replace(' ', '_', mb_strtolower($j)), $sel), self::KOLOM);

                        if (array_diff(['tipe', 'pertanyaan', 'kunci'], $indeks) !== []) {
                            throw ValidationException::withMessages(['berkas' => 'Baris pertama harus berisi judul kolom template (tipe, pertanyaan, opsi_a, …, kunci).']);
                        }

                        continue;
                    }

                    $data = [];

                    foreach ($indeks as $i => $kolom) {
                        $data[$kolom] = $sel[$i] ?? '';
                    }

                    if (implode('', $data) === '') {
                        continue;
                    }

                    if (count($hasil) >= self::MAKS_BARIS) {
                        throw ValidationException::withMessages(['berkas' => 'Maksimal '.self::MAKS_BARIS.' soal per berkas.']);
                    }

                    $hasil[] = ['_baris' => (int) $nomor, ...$data];
                }

                break; // hanya lembar pertama
            }
        } catch (OpenSpoutException) {
            throw ValidationException::withMessages(['berkas' => 'Berkas Excel rusak atau tidak dapat dibaca.']);
        } finally {
            $reader->close();
        }

        return $hasil !== [] ? $hasil : throw ValidationException::withMessages(['berkas' => 'Berkas tidak berisi soal.']);
    }

    /**
     * Satu baris Excel → masukan butir untuk SimpanSoalBank.
     *
     * @param  array<string, mixed>  $baris
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public static function keButir(array $baris): array
    {
        $ambil = fn (string $k): string => trim(is_scalar($baris[$k] ?? null) ? (string) $baris[$k] : '');
        $jenis = self::TIPE[(string) preg_replace('/[^a-z]/', '', mb_strtolower($ambil('tipe')))] ?? throw ValidationException::withMessages(['tipe' => "Tipe \"{$ambil('tipe')}\" tidak dikenali."]);
        $kunci = $ambil('kunci');
        $opsi = [];

        foreach (['A', 'B', 'C', 'D', 'E', 'F'] as $huruf) {
            if (($t = $ambil('opsi_'.mb_strtolower($huruf))) !== '') {
                $opsi[] = ['k' => $huruf, 't' => $t];
            }
        }

        $html = fn (array $daftar): array => array_map(fn (array $o): array => ['k' => $o['k'], 't' => HtmlSoal::dariTeks($o['t'])], $daftar);
        [$opsiJson, $kunciJson] = match ($jenis) {
            JenisSoal::Pg => [$html($opsi), mb_strtoupper($kunci)],
            JenisSoal::PgKompleks => [$html($opsi), self::pecah(mb_strtoupper($kunci))],
            JenisSoal::Bs => [$html($opsi), self::benarSalah($opsi, $kunci)],
            JenisSoal::Menjodohkan => self::jodoh($opsi),
            default => [null, ['rubrik' => HtmlSoal::dariTeks($kunci), 'kata_kunci' => $ambil('kata_kunci')]],
        };

        return array_filter([
            'jenis' => $jenis->value,
            'pertanyaan' => HtmlSoal::dariTeks($ambil('pertanyaan')),
            'bobot' => str_replace(',', '.', $ambil('bobot')),
            'level_kognitif' => mb_strtoupper($ambil('level')),
            'mode_skor' => mb_strtolower($ambil('mode_skor')),
            'pembahasan' => HtmlSoal::dariTeks($ambil('pembahasan')),
        ], fn (string $v): bool => $v !== '') + ['pertanyaan' => '', 'opsi_json' => $opsiJson, 'kunci_json' => $kunciJson];
    }

    /** @return list<string> */
    private static function pecah(string $kunci): array
    {
        return array_values(array_filter(preg_split('/[\s,;]+/u', $kunci) ?: [], fn (string $k): bool => $k !== ''));
    }

    /**
     * @param  list<array{k: string, t: string}>  $opsi
     * @return array<string, string>
     */
    private static function benarSalah(array $opsi, string $kunci): array
    {
        $nilai = array_map(fn (string $k): string => match (mb_strtolower($k)) {
            'b', 'benar', 't', 'true', 'ya' => 'B',
            's', 'salah', 'f', 'false', 'tidak' => 'S',
            default => '',
        }, self::pecah($kunci));

        if (count($nilai) !== count($opsi)) {
            throw ValidationException::withMessages(['kunci' => 'Jumlah kunci benar–salah ('.count($nilai).') tidak sama dengan jumlah pernyataan ('.count($opsi).').']);
        }

        return array_combine(array_column($opsi, 'k'), $nilai);
    }

    /**
     * @param  list<array{k: string, t: string}>  $opsi
     * @return array{0: array{kiri: list<array{k: string, t: string}>, kanan: list<array{k: string, t: string}>}, 1: array<int, string>}
     */
    private static function jodoh(array $opsi): array
    {
        [$kiri, $kanan, $kunci] = [[], [], []];

        foreach ($opsi as $i => $o) {
            $bagian = array_map(trim(...), explode('=', $o['t'], 2));

            if (count($bagian) !== 2 || $bagian[1] === '') {
                throw ValidationException::withMessages(['opsi' => "Opsi {$o['k']} harus berbentuk \"premis = jawaban\"."]);
            }

            $kanan[] = ['k' => "k{$i}", 't' => HtmlSoal::dariTeks($bagian[1])];

            if ($bagian[0] !== '') {
                $kiri[] = ['k' => (string) $i, 't' => HtmlSoal::dariTeks($bagian[0])];
                $kunci[$i] = "k{$i}";
            }
        }

        return [['kiri' => $kiri, 'kanan' => $kanan], $kunci];
    }

    /** Awalan `'` dari pengaman formula dibuang; angka bulat tidak menjadi 1.0. */
    private static function teks(mixed $v): string
    {
        return match (true) {
            is_bool($v) => $v ? 'Benar' : 'Salah',
            is_scalar($v) => trim((string) preg_replace("/^'(?=[=+\\-@])/", '', trim((string) $v))),
            default => '',
        };
    }
}
