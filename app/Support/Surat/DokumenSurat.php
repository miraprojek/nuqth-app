<?php

namespace App\Support\Surat;

use App\Enums\StatusLayanan;
use App\Models\DokumenVerifikasi;
use App\Models\SuratKeluar;
use App\Queries\Surat\DataSurat;
use App\Support\Dokumen\DokumenAkademik;
use Illuminate\Support\Str;
use LogicException;

/** PDF surat resmi (Tahap 12G-2). Surat yang pernah sah SELALU dirender dari `data` beku; draf disusun dari data terbaru, bertanda DRAF dan tanpa QR. */
final class DokumenSurat
{
    public function __construct(private readonly DokumenAkademik $pdf, private readonly DataSurat $data) {}

    /** Banyak surat = satu berkas; tiap surat mulai di halaman baru. */
    public function pdf(SuratKeluar ...$surat): string
    {
        return $this->pdf->pdf('dokumen.surat.surat', ['lembar' => array_map($this->lembar(...), array_values($surat))]);
    }

    public static function nama(SuratKeluar $s): string
    {
        return Str::slug($s->jenis_surat->value.'-'.($s->nomor === null ? 'draf-'.$s->id : str_replace('/', '-', $s->nomor))).'.pdf';
    }

    /** @return array{d: array<string, mixed>, qr: array{kode: string, url: string}|null, tanda: string|null, logo: string|null, logoKanan: string|null} */
    private function lembar(SuratKeluar $s): array
    {
        if (! $s->resmi()) {
            throw new LogicException("Surat {$s->id} bukan surat resmi.");
        }

        $beku = $s->data;
        $d = $beku ?? $this->data->susun($s);
        $dok = $beku === null ? null : DokumenVerifikasi::query()->withoutGlobalScope('unit')->find($s->dokumen_verifikasi_id);

        if ($beku !== null && $dok === null) {
            throw new LogicException("Surat sah {$s->id} tanpa QR.");
        }

        $logo = LogoSurat::dataUri($d['kop']['logo']);
        $yayasan = LogoSurat::dataUri($d['kop']['logo_yayasan']);

        return [
            'd' => $d, 'qr' => $dok === null ? null : ['kode' => $dok->kode, 'url' => $dok->url()],
            'tanda' => match ($s->status) {
                StatusLayanan::Disahkan => null,
                StatusLayanan::Dicabut => 'DICABUT',
                StatusLayanan::Diganti => 'DIGANTI',
                default => 'DRAF',
            },
            'logo' => $yayasan ?? $logo, 'logoKanan' => $yayasan === null ? null : $logo,
        ];
    }
}
