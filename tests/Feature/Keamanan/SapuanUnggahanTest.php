<?php

use App\Actions\Ujian\ImporNilaiTulis;
use App\Actions\Ujian\KirimNaskah;
use Illuminate\Support\Str;
use Symfony\Component\Finder\Finder;

/*
 * Setiap isian unggah wajib membatasi tipe dan ukuran, serta menyimpan di disk privat (ASVS V12.1.1, V12.4.1).
 * Berkas publik hanya untuk konten yang memang tayang di Portal Publik atau diputar perangkat bel.
 */
const UNGGAH_PUBLIK = ['PengaturanPondok.php', 'BelSuaraResource.php', 'BeritaResource.php', 'GaleriPondokResource.php'];

/** @return list<array{berkas: string, rantai: string}> tiap `FileUpload::make(...)` beserta rantai pemanggilannya */
function isianUnggah(): array
{
    $hasil = [];

    foreach (Finder::create()->files()->in(app_path())->name('*.php') as $f) {
        $isi = $f->getContents();
        preg_match_all('/FileUpload::make\(/', $isi, $cocok, PREG_OFFSET_CAPTURE);

        foreach ($cocok[0] as [, $awal]) {
            $dalam = 0;
            for ($i = $awal; $i < strlen($isi); $i++) {
                $dalam += str_contains('([{', $isi[$i]) ? 1 : (str_contains(')]}', $isi[$i]) ? -1 : 0);
                if ($dalam < 0 || ($dalam === 0 && str_contains(',;', $isi[$i]))) {
                    break;
                }
            }
            $hasil[] = ['berkas' => $f->getFilename(), 'rantai' => substr($isi, $awal, $i - $awal)];
        }
    }

    return $hasil;
}

it('membatasi tipe, ukuran, dan disk setiap FileUpload', function () {
    $langgar = [];

    foreach ($isian = isianUnggah() as ['berkas' => $berkas, 'rantai' => $r]) {
        $disk = str_contains($r, "disk('local')") || preg_match('/disk\((KirimNaskah|ImporNilaiTulis)::DISK\)/', $r) === 1
            || (in_array($berkas, UNGGAH_PUBLIK, true) && str_contains($r, "disk('public')"));

        if (! $disk || ! str_contains($r, 'maxSize(') || preg_match('/acceptedFileTypes\(|->image\(/', $r) !== 1) {
            $langgar[] = "{$berkas}: ".Str::squish(substr($r, 0, 80));
        }
    }

    expect($langgar)->toBe([])->and(count($isian))->toBeGreaterThanOrEqual(27);
});

it('memakai disk privat untuk konstanta disk unggahan', function () {
    expect(KirimNaskah::DISK)->toBe('local')->and(ImporNilaiTulis::DISK)->toBe('local');
});

it('menyimpan unggahan formulir lewat storeAs hanya di disk privat', function () {
    $langgar = [];

    foreach (Finder::create()->files()->in(app_path())->name('*.php') as $f) {
        preg_match_all('/->(?:storeAs|store|storePublicly|storePubliclyAs)\([^;]*;/', $f->getContents(), $m);
        foreach ($m[0] as $baris) {
            if (! str_ends_with($baris, "'local');")) {
                $langgar[] = $f->getFilename().': '.$baris;
            }
        }
    }

    expect($langgar)->toBe([]);
});
