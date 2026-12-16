<?php

namespace App\Support\Publik\Demo;

use App\Support\Publik\OlahGambar;
use GdImage;
use Illuminate\Support\Facades\File;

/**
 * `php artisan publik:aset-demo` (D-117): menyiapkan aset lokal Portal Publik di public/images/publik/.
 *
 * - Foto: bila pemilik menaruh foto di resources/aset-publik/sumber/ (hero*, kartu*, pendukung* — atau nama bebas,
 *   dipetakan berurutan 3 hero → 8 kartu → sisanya pendukung), foto itu yang diolah. Bila tidak ada, dibuat ilustrasi
 *   GD sementara. Tiap berkas menghasilkan <nama>.webp + varian OlahGambar::VARIAN.
 * - Awan: awan-bawah-1/2 & awan-atas dari folder sumber bila ada; bila hanya ada awan.png/awan.webp, tekstur itu dipakai
 *   untuk ketiga lapis (lapis atas dibalik vertikal); selain itu dibuat GD (gradasi kabut lembut).
 * - pola-bintang8.svg, ikon PWA, dan manifest.json (dibaca DemoPublikSeeder).
 */
final class PembuatAsetDemo
{
    /** Ilustrasi pengganti: nama => [subjek, suasana, kategori]. */
    public const ADEGAN = [
        'hero-1' => ['masjid', 'subuh', 'tahfidz'],
        'hero-2' => ['asrama', 'senja', 'asrama'],
        'hero-3' => ['gedung', 'pagi', 'akademik'],
        'kartu-1' => ['masjid', 'malam', 'tahfidz'],
        'kartu-2' => ['gedung', 'subuh', 'akademik'],
        'kartu-3' => ['asrama', 'senja', 'asrama'],
        'kartu-4' => ['asrama', 'pagi', 'asrama'],
        'kartu-5' => ['lab', 'malam', 'fasilitas'],
        'kartu-6' => ['perpustakaan', 'senja', 'fasilitas'],
        'kartu-7' => ['masjid', 'senja', 'fasilitas'],
        'kartu-8' => ['tenda', 'malam', 'kegiatan'],
        'pendukung-1' => ['asrama', 'subuh', 'asrama'],
        'pendukung-2' => ['masjid', 'pagi', 'tahfidz'],
        'pendukung-3' => ['gedung', 'senja', 'akademik'],
        'pendukung-4' => ['tenda', 'subuh', 'kegiatan'],
    ];

    private const UKURAN = ['hero' => [2400, 1500], 'kartu' => [1218, 1608], 'pendukung' => [1600, 1200]];

    private const EKSTENSI = ['jpg', 'jpeg', 'png', 'webp'];

    /** @var array<int, string> */
    public array $log = [];

    public function __construct(
        private readonly string $sumber,
        private readonly string $tujuan,
    ) {}

    public static function bawaan(): self
    {
        return new self(resource_path('aset-publik/sumber'), public_path('images/publik'));
    }

    /** @return array{foto: array<int, array<string, mixed>>, awan: array<int, string>} */
    public function jalankan(bool $paksa = false): array
    {
        File::ensureDirectoryExists($this->tujuan.'/demo');
        $foto = $this->foto($paksa);
        $awan = $this->awan($paksa);
        $this->polaBintang();
        $this->ikonPwa();

        $manifest = ['dibuat' => now()->toIso8601String(), 'foto' => $foto, 'awan' => $awan];
        File::put($this->tujuan.'/demo/manifest.json', (string) json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        return ['foto' => $foto, 'awan' => $awan];
    }

    /** @return array<int, array<string, mixed>> */
    private function foto(bool $paksa): array
    {
        $peta = $this->petaSumber();
        $hasil = [];

        foreach (self::ADEGAN as $nama => [$subjek, $suasana, $kategori]) {
            $jenis = explode('-', $nama)[0];
            $target = $this->tujuan."/demo/{$nama}.webp";
            $asal = $peta[$nama] ?? null;

            if (! $paksa && File::exists($target) && $asal === null && $this->variannyaLengkap($nama)) {
                $hasil[] = ['nama' => $nama, 'jenis' => $jenis, 'kategori' => $kategori, 'asal' => 'ilustrasi'];

                continue;
            }

            if ($asal !== null) {
                $img = OlahGambar::muat($asal);
                $img = OlahGambar::ubah($img, 2400, null);
                $this->log[] = "{$nama}: foto ".basename($asal);
            } else {
                [$w, $h] = self::UKURAN[$jenis];
                $img = IlustrasiDemo::buat($w, $h, $subjek, $suasana, crc32($nama));
                $this->log[] = "{$nama}: ilustrasi GD ({$subjek}, {$suasana})";
            }

            $this->simpanDenganVarian($nama, $img);
            $hasil[] = ['nama' => $nama, 'jenis' => $jenis, 'kategori' => $kategori, 'asal' => $asal ? 'foto' : 'ilustrasi'];
        }

        return $hasil;
    }

    private function variannyaLengkap(string $nama): bool
    {
        foreach (array_keys(OlahGambar::VARIAN) as $v) {
            if (! File::exists($this->tujuan."/demo/{$nama}-{$v}.webp")) {
                return false;
            }
        }

        return true;
    }

    private function simpanDenganVarian(string $nama, GdImage $img): void
    {
        File::put($this->tujuan."/demo/{$nama}.webp", OlahGambar::webp($img, 80));

        foreach (OlahGambar::VARIAN as $varian => [$w, $h, $mutu]) {
            File::put($this->tujuan."/demo/{$nama}-{$varian}.webp", OlahGambar::webp(OlahGambar::ubah($img, $w, $h), $mutu));
        }
    }

    /**
     * Peta foto sumber ke nama target. Awalan hero/kartu/pendukung dihormati (diurutkan alami);
     * berkas lain mengisi slot kosong berurutan.
     *
     * @return array<string, string>
     */
    private function petaSumber(): array
    {
        if (! File::isDirectory($this->sumber)) {
            return [];
        }

        $berkas = collect(File::files($this->sumber))
            ->filter(fn ($f) => in_array(strtolower($f->getExtension()), self::EKSTENSI, true))
            ->reject(fn ($f) => str_starts_with(strtolower($f->getFilename()), 'awan'))
            ->sortBy(fn ($f) => $f->getFilename(), SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        $peta = [];
        $bebas = [];
        $penghitung = ['hero' => 0, 'kartu' => 0, 'pendukung' => 0];

        foreach ($berkas as $f) {
            $kecil = strtolower($f->getFilename());
            $jenis = collect(array_keys($penghitung))->first(fn ($j) => str_starts_with($kecil, $j));

            if ($jenis !== null) {
                $nama = $jenis.'-'.(++$penghitung[$jenis]);
                if (array_key_exists($nama, self::ADEGAN)) {
                    $peta[$nama] = $f->getPathname();

                    continue;
                }
            }
            $bebas[] = $f->getPathname();
        }

        foreach (array_keys(self::ADEGAN) as $nama) {
            if ($bebas === []) {
                break;
            }
            if (! isset($peta[$nama])) {
                $peta[$nama] = array_shift($bebas);
            }
        }

        return $peta;
    }

    /** @return array<int, string> */
    private function awan(bool $paksa): array
    {
        $lapis = [
            'awan-bawah-1' => [2400, 700, 'bawah', 1.0],
            'awan-bawah-2' => [2400, 640, 'bawah', 0.8],
            'awan-atas' => [2400, 520, 'atas', 0.7],
        ];
        $umum = $this->cariSumber('awan');

        foreach ($lapis as $nama => [$w, $h, $arah, $rapat]) {
            $target = $this->tujuan."/demo/{$nama}.webp";
            $khusus = $this->cariSumber($nama);

            if ($khusus !== null || $umum !== null) {
                $img = OlahGambar::ubah(OlahGambar::muat($khusus ?? (string) $umum), $w, $h);
                if ($khusus === null && $arah === 'atas') {
                    imageflip($img, IMG_FLIP_VERTICAL);
                }
                $this->log[] = "{$nama}: tekstur kustom ".basename($khusus ?? (string) $umum);
            } elseif (! $paksa && File::exists($target)) {
                continue;
            } else {
                $img = AwanDemo::buat($w, $h, crc32($nama), $arah, $rapat);
                $this->log[] = "{$nama}: awan GD";
            }

            File::put($target, OlahGambar::webp($img, 82));
        }

        return array_map(fn ($n) => "{$n}.webp", array_keys($lapis));
    }

    private function cariSumber(string $nama): ?string
    {
        foreach (self::EKSTENSI as $ext) {
            $p = $this->sumber."/{$nama}.{$ext}";
            if (File::exists($p)) {
                return $p;
            }
        }

        return null;
    }

    private function polaBintang(): void
    {
        $svg = <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" width="96" height="96" viewBox="0 0 96 96" fill="none" stroke="#C9A227" stroke-width="1" opacity="0.5"><g transform="translate(48 48)"><rect x="-18" y="-18" width="36" height="36"/><rect x="-18" y="-18" width="36" height="36" transform="rotate(45)"/><circle r="6"/></g><path d="M0 48h12M84 48h12M48 0v12M48 84v12"/></svg>
SVG;
        File::put($this->tujuan.'/pola-bintang8.svg', $svg);
    }

    /** Ikon PWA 192/512 + maskable: bintang-8 Kuningan di atas Obsidian Zamrud. */
    private function ikonPwa(): void
    {
        File::ensureDirectoryExists($this->tujuan.'/ikon');

        foreach ([192 => 'ikon-192', 512 => 'ikon-512', 513 => 'ikon-maskable-512'] as $ukuran => $nama) {
            $s = min($ukuran, 512);
            $img = imagecreatetruecolor($s, $s);
            imagealphablending($img, true);
            $latar = (int) imagecolorallocate($img, 0x07, 0x12, 0x0F);
            imagefilledrectangle($img, 0, 0, $s, $s, $latar);
            // Cahaya zamrud lembut di tengah.
            for ($i = 30; $i >= 1; $i--) {
                $r = (int) ($s * 0.48 * $i / 30);
                imagefilledellipse($img, (int) ($s / 2), (int) ($s / 2), $r * 2, $r * 2, (int) imagecolorallocatealpha($img, 0x0B, 0x5D, 0x4B, 127 - (int) (5 * (1 - $i / 30) * 4)));
            }
            $skala = $ukuran === 513 ? 0.26 : 0.34; // maskable: zona aman 80%
            $emas = (int) imagecolorallocate($img, 0xC9, 0xA2, 0x27);
            foreach ([0, M_PI / 4] as $putar) {
                $titik = [];
                for ($k = 0; $k < 4; $k++) {
                    $sudut = $putar + $k * M_PI / 2 + M_PI / 4;
                    $titik[] = (int) ($s / 2 + cos($sudut) * $s * $skala);
                    $titik[] = (int) ($s / 2 + sin($sudut) * $s * $skala);
                }
                imagefilledpolygon($img, $titik, $emas);
            }
            imagefilledellipse($img, (int) ($s / 2), (int) ($s / 2), (int) ($s * $skala * 0.75), (int) ($s * $skala * 0.75), $latar);
            imagepng($img, $this->tujuan."/ikon/{$nama}.png", 9);
        }
    }
}
