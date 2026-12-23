<?php

namespace App\Support\Dokumen;

use App\Models\LaporanKepribadian;
use App\Queries\Kepribadian\DataLaporanKepribadian;
use LogicException;

/**
 * PDF Laporan Kepribadian (Tahap 12E-3). Laporan terbit SELALU dirender dari `data` beku, di panel, Portal, dan Brankas,
 * supaya arsip dan verifikasi QR tidak berubah. Draf dirender dari data terbaru dengan tanda DRAF dan tanpa QR.
 */
final class DokumenKepribadian
{
    public function __construct(private readonly DokumenAkademik $pdf, private readonly DataLaporanKepribadian $data) {}

    /** Banyak laporan = satu berkas; tiap santri mulai di halaman baru. */
    public function laporan(LaporanKepribadian ...$laporan): string
    {
        return $this->pdf->pdf('dokumen.kepribadian.laporan', ['lembar' => array_map(function (LaporanKepribadian $l): array {
            $l->loadMissing(['santri', 'kelas', 'verifikasi']);

            if (! $l->terbit()) {
                return ['d' => $this->data->untuk($l->santri, $l->kelas ?? throw new LogicException('Laporan draf tanpa kelas tidak bisa dipratinjau.'), $l->semester, $l), 'qr' => null];
            }

            if ($l->data === null || $l->verifikasi === null) {
                throw new LogicException("Laporan terbit {$l->id} tanpa isi beku atau QR.");
            }

            return ['d' => $l->data, 'qr' => ['kode' => $l->verifikasi->kode, 'url' => $l->verifikasi->url()]];
        }, array_values($laporan))]);
    }
}
