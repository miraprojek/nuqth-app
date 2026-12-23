<?php

namespace App\Support\Impor;

use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

/**
 * Pembaca berkas hasil KM lama (Excel ALMAS/ekspor GAS): kolom NIS, lalu JAWABAN (80 karakter) atau kolom KM-001…KM-080,
 * serta TANGGAL dan KODE yang opsional. Isi tetap divalidasi `ImporHasilKmLama`.
 */
final class BerkasKmLama
{
    private const MAKS_BARIS = 1000;

    /** @return list<array{nis: string, jawaban: string|list<string>, tanggal: string|null, kode: string|null}> */
    public static function baca(string $path, string $nama): array
    {
        $reader = match (mb_strtolower(pathinfo($nama, PATHINFO_EXTENSION))) {
            'xlsx' => new XlsxReader,
            'csv' => new CsvReader,
            default => throw ValidationException::withMessages(['berkas' => 'Berkas harus .xlsx atau .csv.']),
        };
        $kolom = null;
        $hasil = [];
        $reader->open($path);

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $sel = array_map(fn (Cell $c): string => self::teks($c->getValue()), $row->getCells());

                    if ($kolom === null) {
                        $kolom = self::kolom($sel);

                        continue;
                    }

                    $nis = $sel[$kolom['nis']] ?? '';

                    if ($nis === '') {
                        continue;
                    }

                    if (count($hasil) >= self::MAKS_BARIS) {
                        throw ValidationException::withMessages(['berkas' => 'Berkas lebih dari '.self::MAKS_BARIS.' baris. Pecah menjadi beberapa berkas.']);
                    }

                    $hasil[] = [
                        'nis' => $nis,
                        'jawaban' => $kolom['jawaban'] !== null ? ($sel[$kolom['jawaban']] ?? '') : array_map(fn (int $i): string => $sel[$i] ?? '', $kolom['butir']),
                        'tanggal' => $kolom['tanggal'] === null ? null : (($sel[$kolom['tanggal']] ?? '') ?: null),
                        'kode' => $kolom['kode'] === null ? null : (($sel[$kolom['kode']] ?? '') ?: null),
                    ];
                }

                break; // hanya lembar pertama
            }
        } finally {
            $reader->close();
        }

        return $hasil !== [] ? $hasil : throw ValidationException::withMessages(['berkas' => 'Berkas tidak berisi data.']);
    }

    /**
     * @param  array<int, string>  $judul
     * @return array{nis: int, jawaban: int|null, tanggal: int|null, kode: int|null, butir: list<int>}
     */
    private static function kolom(array $judul): array
    {
        $judul = array_map(fn (string $j): string => mb_strtoupper(trim($j)), $judul);
        $cari = fn (string $n): ?int => ($i = array_search($n, $judul, true)) === false ? null : (int) $i;
        $butir = array_filter($judul, fn (string $j): bool => preg_match('/^KM-\d{3}$/', $j) === 1);
        asort($butir);
        $nis = $cari('NIS');

        if ($nis === null || ($cari('JAWABAN') === null && $butir === [])) {
            throw ValidationException::withMessages(['berkas' => 'Baris pertama harus berisi judul NIS dan JAWABAN, atau NIS dan KM-001 sampai KM-080.']);
        }

        return ['nis' => $nis, 'jawaban' => $cari('JAWABAN'), 'tanggal' => $cari('TANGGAL'), 'kode' => $cari('KODE'), 'butir' => array_keys($butir)];
    }

    private static function teks(mixed $v): string
    {
        return match (true) {
            $v instanceof \DateTimeInterface => $v->format('Y-m-d'),
            is_bool($v) => $v ? '1' : '0',
            is_scalar($v) => trim((string) $v),
            default => '',
        };
    }
}
