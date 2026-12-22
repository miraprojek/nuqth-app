<?php

namespace App\Support\Dokumen;

use App\Models\Transkrip;
use App\Queries\Rapor\DataRaporPondok;

/** PDF dokumen kelulusan (Tahap 12D-2). Isinya dari baris yang sudah dibekukan; hanya merender. */
final class DokumenKelulusan
{
    public function __construct(private readonly DokumenAkademik $pdf) {}

    public function transkrip(Transkrip $t): string
    {
        $isi = $t->data;
        $kota = (string) ($isi['lembaga']['kota'] ?? $isi['kop']['kota'] ?? '');

        return $this->pdf->pdf("dokumen.transkrip.{$this->templat($t)}", [
            't' => $isi,
            'nomor' => $t->nomor,
            'foto' => FotoSantriPdf::dataUri($t->santri),
            'tanggal' => DataRaporPondok::tanggal($t->diterbitkan_pada ?? now(), $kota)['id'],
            'qr' => ['kode' => $t->verifikasi->kode, 'url' => $t->verifikasi->url()],
        ]);
    }

    private function templat(Transkrip $t): string
    {
        return $t->jalur->value === 'pondok_tmi' ? 'pondok' : 'formal';
    }
}
