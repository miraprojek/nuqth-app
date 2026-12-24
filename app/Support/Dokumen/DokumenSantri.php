<?php

namespace App\Support\Dokumen;

use App\Models\IzinSantri;
use App\Models\MutasiSantri;
use App\Models\Santri;
use App\Models\Unit;
use App\Models\Yayasan;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Pembuat PDF dokumen santri (SPEC §6.1): kartu santri CR80 portrait depan-belakang, buku induk,
 * dan surat mutasi. Hanya membaca data; pencatatan akses lewat Action CatatCetakDokumen.
 */
final class DokumenSantri
{
    /** CR80 portrait (54 × 85,6 mm) dalam point. */
    private const KARTU_PT = [0, 0, 153.07, 242.65];

    /**
     * Kartu santri portrait: satu kartu dua halaman (printer PVC), atau lembar A4 3 × 3 bolak-balik (D-231).
     *
     * @param  Collection<int, Santri>  $santri
     */
    public function kartu(Collection $santri, bool $a4 = false): string
    {
        $isi = Pdf::loadView($a4 ? 'dokumen.kartu-santri-a4' : 'dokumen.kartu-santri', $this->dataKartu($santri))
            ->setPaper($a4 ? 'a4' : self::KARTU_PT)->output();
        gc_collect_cycles(); // rujukan melingkar DomPDF, sama seperti DokumenAkademik::pdf()

        return $isi;
    }

    /**
     * @param  Collection<int, Santri>  $santri
     * @return array<string, mixed>
     */
    public function dataKartu(Collection $santri): array
    {
        $pondok = $this->pondok();
        $janji = trim($pondok['janji']);

        return [
            'kartu' => DataKartuSantri::untuk($santri),
            'pola' => DataKartuSantri::pola(),
            'janji' => $janji !== '' && mb_strlen($janji) <= DataKartuSantri::MAKS_JANJI ? $janji : null,
            'sponsor' => $pondok['sponsor'],
        ];
    }

    public function bukuInduk(Santri $santri): string
    {
        $santri->loadMissing([
            'unit',
            'kelas',
            'wali',
            'riwayatKelas' => fn ($q) => $q->withoutGlobalScopes()->with(['kelas' => fn ($k) => $k->withoutGlobalScopes()->withTrashed()->with('tahunAjaran')])->orderBy('mulai'),
            'mutasi' => fn ($q) => $q->orderBy('tanggal'),
        ]);

        return app(DokumenAkademik::class)->pdf('dokumen.buku-induk', [
            'santri' => $santri,
            'kop' => DokumenAkademik::kop(null),
            'foto' => $this->gambar($santri->foto, 'local'),
        ]);
    }

    public function suratMutasi(MutasiSantri $mutasi): string
    {
        $mutasi->loadMissing(['santri' => fn ($q) => $q->withoutGlobalScopes()->withTrashed(), 'unitAsal', 'unitTujuan']);
        $unit = $mutasi->unitAsal ?? $mutasi->unitTujuan;

        return app(DokumenAkademik::class)->pdf('dokumen.surat-mutasi', [
            'mutasi' => $mutasi,
            'santri' => $mutasi->santri,
            'kop' => DokumenAkademik::kop($unit?->id),
            'penandatangan' => $unit instanceof Unit ? $unit->kepala?->name : null,
        ]);
    }

    public function suratIzin(IzinSantri $izin): string
    {
        $izin->loadMissing(['santri' => fn ($q) => $q->withoutGlobalScopes()->withTrashed()->with(['kelas' => fn ($k) => $k->withoutGlobalScopes()]), 'unit', 'pemutus']);

        return app(DokumenAkademik::class)->pdf('dokumen.surat-izin', [
            'izin' => $izin,
            'santri' => $izin->santri,
            'kop' => DokumenAkademik::kop(null),
            'qr' => $this->qr('NUQTH:IZN:'.$izin->nomor),
            'ukuranKertas' => [148, 210],
        ], kertas: 'a5');
    }

    /**
     * Identitas pondok untuk kop & kartu.
     *
     * @return array{nama: string, alamat: string, telepon: string, email: string, kota: string, logo: string|null, janji: string, sponsor: list<string>, yayasan: string|null}
     */
    private function pondok(): array
    {
        $sponsor = pengaturan('pondok.sponsor_kartu', []);

        return [
            'nama' => (string) pengaturan('pondok.nama', 'Pondok Pesantren'),
            'alamat' => (string) pengaturan('pondok.alamat', ''),
            'telepon' => (string) pengaturan('pondok.telepon', ''),
            'email' => (string) pengaturan('pondok.email', ''),
            'kota' => (string) pengaturan('pondok.kota_ttd', ''),
            'logo' => $this->gambar(pengaturan('pondok.logo'), 'public'),
            'janji' => (string) pengaturan('pondok.janji_santri', ''),
            'sponsor' => array_values(array_filter(array_map(
                fn (mixed $p): ?string => $this->gambar($p, 'public'),
                array_slice(is_array($sponsor) ? $sponsor : [], 0, 4),
            ))),
            'yayasan' => Yayasan::query()->value('nama'),
        ];
    }

    /** QR sebagai data URI SVG (dompdf merender SVG lewat php-svg-lib). */
    public function qr(string $isi, int $ukuran = 160, int $tepi = 1): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle($ukuran, $tepi), new SvgImageBackEnd)))->writeString($isi);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    /** Pas foto santri (disk privat) sebagai data URI; null bila belum ada. */
    public function fotoSantri(?string $path): ?string
    {
        return $this->gambar($path, 'local');
    }

    /** Gambar di disk publik (mis. logo pondok) sebagai data URI. */
    public function gambarPublik(string $path): ?string
    {
        return $this->gambar($path, 'public');
    }

    /** Berkas gambar di disk → data URI (tanpa akses jaringan/chroot dompdf). */
    private function gambar(mixed $path, string $disk): ?string
    {
        if (! is_string($path) || $path === '' || ! Storage::disk($disk)->exists($path)) {
            return null;
        }

        $mime = Storage::disk($disk)->mimeType($path) ?: 'image/png';

        if (! in_array($mime, ['image/png', 'image/jpeg', 'image/gif', 'image/svg+xml', 'image/webp'], true)) {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode((string) Storage::disk($disk)->get($path));
    }
}
