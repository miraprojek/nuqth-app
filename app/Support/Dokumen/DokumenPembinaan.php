<?php

namespace App\Support\Dokumen;

use App\Models\Santri;
use App\Models\SuratPanggilan;
use App\Models\Wali;
use App\Queries\Pembinaan\ProgresTahfidz;
use App\Support\Tahfidz\Mushaf;

/**
 * PDF dokumen pembinaan (Fase 5): Surat Panggilan Wali (bernomor, ber-QR) dan Raport Tahfidz (peta 30 juz).
 * Hanya membaca; pencatatan unduhan lewat Action CatatUnduhPembinaan.
 */
final class DokumenPembinaan
{
    public function __construct(
        private readonly DokumenSantri $dokumen,
        private readonly DokumenAkademik $pdf,
        private readonly ProgresTahfidz $progres,
    ) {}

    public function suratPanggilan(SuratPanggilan $surat): string
    {
        $surat->loadMissing(['santri.kelas', 'santri.wali', 'penerbit']);
        $santri = $surat->santri;

        return $this->pdf->pdf('dokumen.surat-panggilan', [
            'surat' => $surat,
            'santri' => $santri,
            'wali' => $santri->wali->sortByDesc(fn (Wali $w): int => (int) data_get($w, 'pivot.is_utama'))->first(),
            'kop' => DokumenAkademik::kop($surat->unit_id),
            'qr' => $this->dokumen->qr('NUQTH:SP:'.$surat->id.':'.($surat->nomor ?? '')),
        ]);
    }

    public function raportTahfidz(Santri $santri): string
    {
        $santri->loadMissing('kelas');

        return $this->pdf->pdf('dokumen.raport-tahfidz', [
            'santri' => $santri,
            'progres' => $this->progres->rinci($santri),
            'juz' => array_map(fn (int $j): array => ['juz' => $j, 'total' => Mushaf::ayatDalamJuz($j)], range(1, Mushaf::JUMLAH_JUZ)),
            'kop' => DokumenAkademik::kop($santri->unit_id),
            'tanggal' => now()->translatedFormat('j F Y'),
        ]);
    }
}
