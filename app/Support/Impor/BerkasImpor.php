<?php

namespace App\Support\Impor;

use App\Enums\JenisImpor;
use DateTimeInterface;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Baca & tulis berkas Pusat Impor (.xlsx/.csv) dengan openspout (D-024).
 * Hanya mengubah berkas menjadi baris input; aturan bisnis tetap di Action Impor*.
 */
final class BerkasImpor
{
    /** Tulis template: lembar "Data" (judul kolom, sel teks) + lembar "Petunjuk". */
    public static function tulisTemplate(JenisImpor $jenis, string $path): void
    {
        $kolom = TemplateImpor::kolom($jenis);
        $teks = (new Style)->withFormat('@');
        $judul = (new Style)->withFontBold(true)->withBackgroundColor('D1FAE5');

        $writer = new Writer;
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Data');
        $writer->addRow(Row::fromValuesWithStyle(array_map(fn (array $k): string => $k['judul'], array_values($kolom)), $judul));

        // Baris kosong bertipe teks agar NIK/NISN/HP tidak berubah jadi angka ilmiah.
        for ($i = 0; $i < 5; $i++) {
            $writer->addRow(Row::fromValuesWithStyle(array_fill(0, count($kolom), ''), $teks));
        }

        $writer->addNewSheetAndMakeItCurrent()->setName('Petunjuk');
        $writer->addRow(Row::fromValuesWithStyle(['Kolom', 'Wajib', 'Contoh isian', 'Keterangan'], $judul));

        foreach ($kolom as $k) {
            $writer->addRow(Row::fromValues([$k['judul'], $k['wajib'] ? 'Ya' : 'Tidak', $k['contoh'], $k['keterangan']]));
        }

        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValues(['Isi data mulai baris ke-2 lembar "Data". Maksimal '.TemplateImpor::MAKS_BARIS.' baris per berkas.']));
        $writer->addRow(Row::fromValues(['Gunakan tombol "Periksa dulu" untuk melihat baris yang valid/galat sebelum menyimpan.']));
        $writer->close();
    }

    /**
     * Baca berkas → daftar baris input (kunci = kunci kolom template) dengan nomor baris Excel.
     *
     * @return list<array<string, mixed>> setiap baris punya kunci `_baris`
     *
     * @throws ValidationException
     */
    public static function baca(JenisImpor $jenis, string $path, string $namaAsli): array
    {
        $ext = mb_strtolower(pathinfo($namaAsli, PATHINFO_EXTENSION));
        $reader = match ($ext) {
            'xlsx' => new XlsxReader,
            'csv' => new CsvReader,
            default => throw ValidationException::withMessages(['berkas' => 'Berkas harus .xlsx atau .csv.']),
        };

        $peta = self::petaJudul($jenis);
        $kolomIndeks = null;
        $baris = [];

        $reader->open($path);

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $nomor => $row) {
                    $nilai = array_map(fn (Cell $c): mixed => self::nilaiSel($c->getValue()), $row->cells);

                    if ($kolomIndeks === null) {
                        $kolomIndeks = self::indeksKolom($nilai, $peta, $jenis);

                        continue;
                    }

                    $data = [];

                    foreach ($kolomIndeks as $i => $kunci) {
                        $data[$kunci] = $nilai[$i] ?? null;
                    }

                    if (array_filter($data, fn (mixed $v): bool => $v !== null) === []) {
                        continue; // baris kosong
                    }

                    if (count($baris) >= TemplateImpor::MAKS_BARIS) {
                        throw ValidationException::withMessages([
                            'berkas' => 'Berkas berisi lebih dari '.TemplateImpor::MAKS_BARIS.' baris data. Pecah menjadi beberapa berkas.',
                        ]);
                    }

                    $baris[] = ['_baris' => (int) $nomor, ...$data];
                }

                break; // hanya lembar pertama ("Data")
            }
        } finally {
            $reader->close();
        }

        if ($kolomIndeks === null || $baris === []) {
            throw ValidationException::withMessages(['berkas' => 'Berkas tidak berisi data. Isi lembar "Data" mulai baris ke-2.']);
        }

        return $baris;
    }

    /** @return array<string, string> judul/kunci (huruf kecil) → kunci */
    private static function petaJudul(JenisImpor $jenis): array
    {
        $peta = [];

        foreach (TemplateImpor::kolom($jenis) as $kunci => $k) {
            $peta[self::normalJudul($k['judul'])] = $kunci;
            $peta[self::normalJudul($kunci)] = $kunci;
        }

        return $peta;
    }

    /**
     * @param  list<mixed>  $judul
     * @param  array<string, string>  $peta
     * @return array<int, string>
     */
    private static function indeksKolom(array $judul, array $peta, JenisImpor $jenis): array
    {
        $indeks = [];

        foreach ($judul as $i => $j) {
            $kunci = $peta[self::normalJudul((string) $j)] ?? null;

            if ($kunci !== null) {
                $indeks[$i] = $kunci;
            }
        }

        $wajib = array_filter(TemplateImpor::kolom($jenis), fn (array $k): bool => $k['wajib']);
        $hilang = array_diff_key($wajib, array_flip($indeks));

        if ($hilang !== []) {
            throw ValidationException::withMessages([
                'berkas' => 'Kolom wajib tidak ditemukan: '.implode(', ', array_map(fn (array $k): string => $k['judul'], $hilang)).'. Gunakan template terbaru.',
            ]);
        }

        return $indeks;
    }

    private static function normalJudul(string $judul): string
    {
        return (string) preg_replace('/[^a-z0-9]+/', '', mb_strtolower($judul));
    }

    private static function nilaiSel(mixed $nilai): mixed
    {
        return match (true) {
            $nilai instanceof DateTimeInterface => $nilai->format('Y-m-d'),
            is_float($nilai) && floor($nilai) === $nilai && abs($nilai) < 1e17 => sprintf('%.0f', $nilai),
            is_int($nilai) => (string) $nilai,
            is_float($nilai) => (string) $nilai,
            is_bool($nilai) => $nilai ? '1' : '0',
            is_string($nilai) => trim($nilai) === '' ? null : trim($nilai),
            default => null,
        };
    }
}
