<?php

use App\Filament\Resources\Kamar\KamarResource;
use App\Filament\Resources\Santri\SantriResource;
use App\Filament\Support\Panduan;
use App\Filament\Support\SubNavigasi;
use App\Support\Pemandu\PetaFitur;
use App\Support\Peran;
use App\Support\Settings;
use App\Support\Tur\RegistriTur;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

/* Penjaga D-248: setiap halaman menu punya panduan yang bisa dirender, dan setiap tur menunjuk elemen yang benar-benar ada. */

/** @return list<class-string> */
function kelasMenu(): array
{
    return array_merge(...array_map(fn (SubNavigasi $s): array => $s->kelas(), SubNavigasi::cases()));
}

it('setiap halaman di menu panel punya panduan yang bisa dirender', function () {
    $kurang = $galat = $kosong = [];

    foreach (kelasMenu() as $kelas) {
        $p = Panduan::untuk([$kelas]);

        if ($p === null) {
            $kurang[] = $kelas;

            continue;
        }

        try {
            $isi = view($p['view'])->render().$p['judul'].$p['ringkas'];
        } catch (Throwable $e) {
            $galat[] = "{$kelas}: {$e->getMessage()}";

            continue;
        }

        // Langkah atau daftar wajib ada, dan tidak boleh ada penanda istilah yang lolos ke pembaca.
        if (! str_contains($isi, '<li>') || preg_match('/\{\{|\{(santri|ustadz|wali|mudir|musyrif)\}/i', $isi) === 1) {
            $kosong[] = $kelas;
        }
    }

    expect(kelasMenu())->not->toBeEmpty()->and($kurang)->toBe([])->and($galat)->toBe([])->and($kosong)->toBe([]);
});

it('halaman yang berbagi view tetap dibedakan judul dan ringkasannya', function () {
    $per = [];

    foreach (kelasMenu() as $kelas) {
        $p = Panduan::untuk([$kelas]);
        $p['ringkas'] === null || $per[] = $p['judul'].'|'.$p['ringkas'];
    }

    expect($per)->toHaveCount(count(array_unique($per)))->and(count($per))->toBeGreaterThan(100);
});

it('tidak ada view panduan yang yatim', function () {
    $peta = array_column((new ReflectionClass(Panduan::class))->getConstant('PETA'), 'view');
    $berkas = array_map(fn ($f): string => 'panduan.'.$f->getBasename('.blade.php'), File::files(resource_path('views/panduan')));

    expect(array_values(array_diff($berkas, $peta)))->toBe([])->and(array_values(array_diff($peta, $berkas)))->toBe([]);
});

it('istilah dari Pengaturan dipakai di judul dan kalimat panduan', function () {
    app(Settings::class)->set('istilah.santri', 'Siswa');

    expect(Panduan::untuk([SantriResource::class]))
        ->toMatchArray(['judul' => 'Data siswa', 'ringkas' => 'Kelola biodata siswa, cetak kartu dan buku induk, serta catat mutasi.']);
});

it('setiap target, alamat, dan menu portal yang disebut tur dan Pemandu benar-benar ada', function () {
    $sumber = collect([...File::allFiles(resource_path('views')), ...File::allFiles(app_path())])
        ->filter(fn ($f): bool => $f->getExtension() === 'php' && ! str_contains($f->getPathname(), 'RegistriTur'))
        ->map(fn ($f): string => $f->getContents())->implode("\n");
    $hilang = [];

    foreach (RegistriTur::semua() as $kunci => $sk) {
        foreach ($sk['langkah'] as $l) {
            foreach (array_filter([$l['target'] ?? null, $l['target_hp'] ?? null]) as $target) {
                str_contains($sumber, $target) || $hilang[] = "{$kunci}: {$target}";
            }
        }

        if (isset($sk['url'])) {
            try {
                Route::getRoutes()->match(request()->create($sk['url']));
            } catch (Throwable) {
                $hilang[] = "{$kunci}: {$sk['url']}";
            }
        }
    }

    foreach ((new ReflectionClass(PetaFitur::class))->getConstant('PORTAL') as [$rute]) {
        Route::has($rute) || $hilang[] = $rute;
    }

    expect($hilang)->toBe([]);
});

it('setiap peran punya tur utama', function () {
    foreach (array_keys(config('nuqth_izin.peran')) as $peran) {
        $zona = in_array($peran, ['santri', 'wali_santri', 'alumni'], true) ? 'portal' : 'admin';

        expect(RegistriTur::utama($peran === Peran::SUPER_ADMIN ? admin() : pengguna($peran), $zona))->not->toBeNull("Peran {$peran} belum punya tur");
    }
});

it('lembar panduan menampilkan kalimat khusus halaman di atas panduan bersama', function () {
    $this->actingAs(admin())->get(KamarResource::getUrl(panel: 'admin'))->assertOk()
        ->assertSee('data-nq-panduan-ringkas', false)->assertSee('Atur kamar, musyrif, dan penempatan santri.');
});
