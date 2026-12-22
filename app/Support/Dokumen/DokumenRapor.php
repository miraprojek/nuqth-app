<?php

namespace App\Support\Dokumen;

/**
 * PDF Rapor 2 Versi (Tahap 12D-1): Buku Rapor Pondok TMI (ID/AR/EN + ASTS + KHS). Data & kode verifikasi
 * disusun Action pemanggil (CetakDokumenRapor); kelas ini hanya merender.
 */
final class DokumenRapor
{
    public function __construct(private readonly DokumenAkademik $pdf) {}

    /**
     * @param  list<array<string, mixed>>  $buku
     * @param  list<string>  $bagian
     */
    public function pondok(array $buku, array $bagian): string
    {
        return $this->pdf->pdf('dokumen.rapor-pondok.buku', ['buku' => $buku, 'bagian' => $bagian]);
    }

    /**
     * @param  list<array<string, mixed>>  $buku
     * @param  list<string>  $bagian
     */
    public function formal(array $buku, array $bagian): string
    {
        return $this->pdf->pdf('dokumen.rapor-formal.buku', ['buku' => $buku, 'bagian' => $bagian]);
    }

    /** @param array<string, mixed> $data hasil CetakLaporanAnalitik */
    public function analitik(array $data): string
    {
        return $this->pdf->pdf('dokumen.analitik.laporan', $data);
    }

    /** @param array<string, mixed> $data hasil CetakProfilPerkembangan */
    public function profil(array $data): string
    {
        return $this->pdf->pdf('dokumen.analitik.profil', $data);
    }
}
