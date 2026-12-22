<?php

namespace App\Support\Dokumen;

use App\Models\Ijazah;
use App\Models\PengaturanIjazah;
use App\Models\Santri;
use App\Models\Transkrip;
use App\Queries\Rapor\DataRaporPondok;
use App\Support\Ijazah\OrnamenIjazah;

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

    /** Ijazah pondok resmi dari baris yang sudah terbit, lengkap dengan QR. */
    public function ijazah(Ijazah $z): string
    {
        return $this->pdf->pdf('dokumen.ijazah.pondok', [
            'i' => $z->data,
            'serial' => $z->serial_no,
            'ornamen' => OrnamenIjazah::dataUri(PengaturanIjazah::untukUnit($z->unit_id)),
            'foto' => $z->santri === null ? null : FotoSantriPdf::dataUri($z->santri),
            'qr' => ['kode' => $z->verifikasi->kode, 'url' => $z->verifikasi->url()],
        ]);
    }

    /**
     * Pratinjau bertanda CONTOH, tanpa QR, dengan garis area aman.
     *
     * @param  array<string, mixed>  $isi
     */
    public function pratinjauIjazah(array $isi, PengaturanIjazah $p, ?Santri $santri = null): string
    {
        return $this->pdf->pdf('dokumen.ijazah.pondok', [
            'i' => $isi, 'serial' => ($p->kode_serial ?: 'KODE').'/'.now()->format('ym').'000', 'ornamen' => OrnamenIjazah::dataUri($p),
            'foto' => $santri === null ? null : FotoSantriPdf::dataUri($santri), 'qr' => null,
        ]);
    }

    private function templat(Transkrip $t): string
    {
        return $t->jalur->value === 'pondok_tmi' ? 'pondok' : 'formal';
    }
}
