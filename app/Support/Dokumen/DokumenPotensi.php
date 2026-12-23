<?php

namespace App\Support\Dokumen;

use App\Models\Kelas;
use App\Models\PotensiDimensi;
use App\Models\PotensiHasil;
use App\Models\PotensiSesi;
use App\Models\PotensiTeks;
use App\Models\Santri;
use App\Queries\Potensi\ProfilPotensi;
use App\Queries\Potensi\RekapPotensi;
use App\Queries\Rapor\DataRaporPondok;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** PDF Analisis Potensi (Tahap 12E-1) di atas Standar PDF Resmi: laporan individu/massal, rekap kelas, konsep, angket kertas, kartu akses. */
final class DokumenPotensi
{
    public function __construct(private readonly DokumenAkademik $pdf, private readonly DokumenSantri $santri) {}

    /** Laporan individu KM; banyak hasil = laporan massal satu berkas, tiap santri mulai di halaman baru. */
    public function individu(PotensiHasil ...$hasil): string
    {
        $kop = [];

        return $this->pdf->pdf('dokumen.potensi.individu', ['lembar' => array_map(function (PotensiHasil $h) use (&$kop): array {
            $kop[$h->unit_id] ??= KopLembaga::untuk($h->sesi->unit);

            return [
                'h' => $h, 'kop' => $kop[$h->unit_id], 'foto' => FotoSantriPdf::dataUri($h->santri), 'banding' => ProfilPotensi::perbandingan($h),
                'tri' => ProfilPotensi::triangulasi($h), 'wali' => $h->kelas?->waliKelas, 'tanggal' => $this->tanggal($h->dihitung_at, $kop[$h->unit_id]['kota']),
                'qr' => ['kode' => $h->verifikasi->kode, 'url' => $h->verifikasi->url()],
            ];
        }, array_values($hasil))]);
    }

    /** @param  Collection<int, Kelas>  $kelas */
    public function rekap(PotensiSesi $sesi, Collection $kelas): string
    {
        $kop = KopLembaga::untuk($sesi->unit);

        return $this->pdf->pdf('dokumen.potensi.rekap', [
            'sesi' => $sesi, 'kelas' => $kelas, 'kop' => $kop, 'tanggal' => $this->tanggal(now(), $kop['kota']),
            'r' => RekapPotensi::sesi($sesi, array_values($kelas->map(fn (Kelas $k): int => $k->id)->all())),
        ], 'landscape');
    }

    /** Sampul + lampiran konsep (teks `konsep`, `saran_umum`, `pertimbangan_karir` dari master). */
    public function konsep(PotensiSesi $sesi, Kelas $kelas): string
    {
        $teks = fn (string $kategori): Collection => PotensiTeks::untuk($sesi->unit_id, $kategori)->values()->toBase();

        return $this->pdf->pdf('dokumen.potensi.konsep', [
            'sesi' => $sesi, 'kelas' => $kelas, 'kop' => KopLembaga::untuk($sesi->unit), 'dimensi' => $sesi->instrumen->dimensiPakai(),
            'konsep' => $teks('konsep'), 'saran' => $teks('saran_umum'), 'karir' => $teks('pertimbangan_karir'), 'karirIntro' => $teks('pertimbangan_karir_intro')->first(), 'tokoh' => $teks('tokoh')->first(),
        ]);
    }

    public function angket(PotensiSesi $sesi): string
    {
        // Hanya nomor dan teks butir: dimensi tidak dicetak supaya jawaban peserta tidak terarah.
        return $this->pdf->pdf('dokumen.potensi.angket', [
            'sesi' => $sesi, 'instrumen' => $sesi->instrumen, 'kop' => KopLembaga::untuk($sesi->unit),
            'butir' => array_values($sesi->instrumen->butirPakai()->pluck('teks')->all()),
        ]);
    }

    /** Kartu akses: NIS, identitas masuk, dan QR ke halaman angket. Tanpa kata sandi atau token. */
    public function kartu(PotensiSesi $sesi, Kelas $kelas): string
    {
        return $this->pdf->pdf('dokumen.potensi.kartu', [
            'sesi' => $sesi, 'kelas' => $kelas, 'qr' => $this->santri->qr(route('portal.potensi')),
            'peserta' => $sesi->peserta([$kelas->id])->map(fn (Santri $s): array => ['nama' => $s->nama, 'nis' => $s->nis, 'masuk' => $s->nisn ?: null, 'akun' => $s->user_id !== null])->all(),
        ]);
    }

    /** @param  Collection<int, PotensiDimensi>  $dimensi
     * @return array<string, string> */
    public static function nama(Collection $dimensi): array
    {
        return $dimensi->mapWithKeys(fn (PotensiDimensi $d): array => [$d->kode => $d->nama])->all();
    }

    private function tanggal(CarbonInterface $t, string $kota): string
    {
        return DataRaporPondok::tanggal($t, $kota)['id'];
    }
}
