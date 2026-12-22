<?php

use App\Models\Santri;
use App\Support\Dokumen\FotoSantriPdf;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Storage;

/* Pas foto 3×4 santri di PDF (D-173). */

beforeEach(fn () => Storage::fake('local'));

/** Gambar uji: setengah kiri merah, setengah kanan biru. */
function gambarPasFotoUji(string $format, int $w = 640, int $h = 480): string
{
    $g = imagecreatetruecolor($w, $h);
    imagefilledrectangle($g, 0, 0, intdiv($w, 2), $h, (int) imagecolorallocate($g, 200, 0, 0));
    imagefilledrectangle($g, intdiv($w, 2), 0, $w, $h, (int) imagecolorallocate($g, 0, 0, 200));
    ob_start();
    match ($format) {
        'png' => imagepng($g), 'webp' => imagewebp($g), default => imagejpeg($g)
    };

    return (string) ob_get_clean();
}

function dataUriFotoUji(?string $path): ?string
{
    return FotoSantriPdf::dataUri((new Santri)->forceFill(['foto' => $path]));
}

it('mengubah JPG/PNG/WebP menjadi JPEG 3:4 data URI', function (string $format) {
    Storage::disk('local')->put("foto/santri/a.{$format}", gambarPasFotoUji($format));
    $uri = (string) dataUriFotoUji("foto/santri/a.{$format}");
    $info = getimagesizefromstring((string) base64_decode(substr($uri, 23)));

    expect($uri)->toStartWith('data:image/jpeg;base64,')
        ->and([$info[0], $info[1], $info[2]])->toBe([300, 400, IMAGETYPE_JPEG]);
})->with(['jpg', 'png', 'webp']);

it('memutar foto sesuai orientasi EXIF', function () {
    // APP1 minimal: TIFF little-endian, satu entri Orientation = 6 (putar 90° searah jarum jam).
    $tiff = 'II'.pack('vV', 42, 8).pack('v', 1).pack('vvVvv', 0x0112, 3, 1, 6, 0).pack('V', 0);
    $app1 = "\xFF\xE1".pack('n', strlen($tiff) + 8)."Exif\0\0".$tiff;
    $jpeg = gambarPasFotoUji('jpg');
    $jpeg = substr($jpeg, 0, 2).$app1.substr($jpeg, 2);
    Storage::disk('local')->put('foto/santri/putar.jpg', $jpeg);

    $img = imagecreatefromstring((string) base64_decode(substr((string) dataUriFotoUji('foto/santri/putar.jpg'), 23)));
    $warna = fn (int $x, int $y): array => imagecolorsforindex($img, (int) imagecolorat($img, $x, $y));

    expect(FotoSantriPdf::orientasi($jpeg))->toBe(6)
        ->and($warna(150, 40)['red'])->toBeGreaterThan(150)   // sisi kiri asal kini di atas
        ->and($warna(150, 360)['blue'])->toBeGreaterThan(150);
});

it('mengembalikan null untuk foto kosong, hilang, rusak, atau path mencurigakan', function (?string $path) {
    Storage::disk('local')->put('foto/santri/rusak.jpg', "\xFF\xD8\xFF bukan gambar");
    Storage::disk('local')->put('rahasia.jpg', gambarPasFotoUji('jpg'));

    expect(dataUriFotoUji($path))->toBeNull();
})->with([null, '', 'foto/santri/hilang.jpg', 'foto/santri/rusak.jpg', 'foto/santri/../../rahasia.jpg', 'foto\\santri\\..\\..\\rahasia.jpg', '/etc/passwd', 'C:/Windows/win.ini', 'http://contoh.test/a.jpg']);

it('templat menampilkan bingkai bila foto tidak ada', function () {
    expect(Blade::render('<x-pdf.pas-foto :src="$foto" />', ['foto' => null]))->toContain('Pas foto 3×4')->not->toContain('<img')
        ->and(Blade::render('<x-pdf.pas-foto :src="$foto" />', ['foto' => 'data:image/jpeg;base64,AA']))->toContain('<img')->not->toContain('Pas foto 3×4');
});
