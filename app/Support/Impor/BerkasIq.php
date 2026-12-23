<?php

namespace App\Support\Impor;

use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

/** Membaca daftar hasil IQ dari biro (.xlsx/.csv). Baris pertama = judul kolom; validasi isi dilakukan `ImporIqEksternal`. */
final class BerkasIq
{
    /** Judul kolom berkas => kunci input Action. */
    public const KOLOM = ['NIS' => 'nis', 'TANGGAL_TES' => 'tanggal_tes', 'ALAT_TES' => 'alat_tes', 'SKALA' => 'skala_skor', 'SKOR' => 'skor_iq', 'KLASIFIKASI' => 'klasifikasi_iq',
        'PSIKOLOG' => 'psikolog_nama', 'SIPP' => 'psikolog_sipp', 'LEMBAGA' => 'lembaga', 'REKOMENDASI' => 'rekomendasi_psikolog', 'BERKAS' => 'berkas'];

    private const WAJIB = ['NIS', 'TANGGAL_TES', 'ALAT_TES', 'SKOR', 'KLASIFIKASI', 'PSIKOLOG', 'BERKAS'];

    /** @return list<array<string, string|null>> */
    public static function baca(string $path, string $nama): array
    {
        $reader = match (mb_strtolower(pathinfo($nama, PATHINFO_EXTENSION))) {
            'xlsx' => new XlsxReader,
            'csv' => new CsvReader,
            default => throw ValidationException::withMessages(['berkas' => 'Berkas harus .xlsx atau .csv.']),
        };
        $judul = null;
        $hasil = [];
        $reader->open($path);

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $sel = array_map(fn (Cell $c): string => self::teks($c->getValue()), $row->getCells());

                    if ($judul === null) {
                        $judul = array_map(fn (string $j): string => mb_strtoupper(trim($j, " \u{FEFF}")), $sel);

                        if (($kurang = array_diff(self::WAJIB, $judul)) !== []) {
                            throw ValidationException::withMessages(['berkas' => 'Judul kolom belum lengkap: '.implode(', ', $kurang).'.']);
                        }
                    } elseif (array_filter($sel, fn (string $v): bool => $v !== '') !== []) {
                        $baris = [];

                        foreach (self::KOLOM as $k => $kunci) {
                            $i = array_search($k, $judul, true);
                            $baris[$kunci] = $i === false ? null : (($sel[$i] ?? '') ?: null);
                        }

                        $hasil[] = $baris;
                    }
                }

                break; // hanya lembar pertama
            }
        } finally {
            $reader->close();
        }

        return $hasil !== [] ? $hasil : throw ValidationException::withMessages(['berkas' => 'Berkas tidak berisi data.']);
    }

    private static function teks(mixed $v): string
    {
        return match (true) {
            $v instanceof \DateTimeInterface => $v->format('Y-m-d'),
            is_scalar($v) => trim((string) $v),
            default => '',
        };
    }
}
