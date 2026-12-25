<?php

use App\Filament\Pages\Pembinaan\ProgresTahfidz;
use App\Filament\Pages\Pembinaan\RekapDisiplin;
use Illuminate\Support\Facades\Blade;
use Symfony\Component\Finder\Finder;

// UI v2 Sesi B (SPEC v1.3 §15A.6–§15A.7, D-115, D-116): lencana satu simbol, palet cetak PDF, kontras amber,
// halaman operasional tanpa HEX inline, kerangka Portal. Hanya lapisan tampilan.

/** @return list<string> isi berkas di bawah $dir yang cocok dengan pola nama */
function berkasDesain(string $dir, string $pola): array
{
    $hasil = [];
    foreach (Finder::create()->files()->in(base_path($dir))->name($pola) as $f) {
        $hasil[$f->getRelativePathname()] = $f->getContents();
    }

    return $hasil;
}

it('lencana status selalu tepat satu simbol + teks untuk setiap jenis', function (string $jenis, string $simbol) {
    $html = Blade::render('<x-nq.status :jenis="$j">✓ Aman</x-nq.status>', ['j' => $jenis]);

    expect(substr_count($html, 'nq-lencana-simbol'))->toBe(1)
        ->and($html)->toContain('aria-hidden="true">'.$simbol.'</span>Aman')
        ->and($html)->not->toContain('✓ Aman');
})->with([
    'ok' => ['ok', '✓'],
    'warn' => ['warn', '▲'],
    'danger' => ['danger', '✕'],
    'info' => ['info', 'ⓘ'],
    'netral' => ['netral', '○'],
    'zamrud' => ['zamrud', '○'],
]);

it('tidak ada slot <x-nq.status> yang diawali simbol, dan label status PHP bebas simbol', function () {
    $pelanggar = [];
    foreach (berkasDesain('resources/views', '*.blade.php') as $nama => $isi) {
        if (preg_match_all('/<x-nq\.status\b(?:[^>]|->)*>\s*([✓✔✗✕✖!▲⚠ⓘ○—])/u', $isi, $m)) {
            $pelanggar[] = $nama;
        }
    }

    expect($pelanggar)->toBe([]);
    foreach (['ok', 'warn', 'danger', ''] as $k) {
        expect(ProgresTahfidz::labelStatus($k))->toMatch('/^\p{L}/u')
            ->and(RekapDisiplin::labelLampu($k === '' ? 'ok' : $k))->toMatch('/^\p{L}/u');
    }
});

it('tidak ada HEX palet lama Toska–Emas di views, css, maupun app', function () {
    $lama = '/#(006D63|00574F|14A094|E5F6F4|D4AF37|F4C447|FDF8E6|F9FBFB|D9EAE7|0B2824|476561|0284C7|E0F2FE)\b/i';
    $pelanggar = [];
    foreach ([['resources/views', '*.php'], ['resources/css', '*.css'], ['resources/js', '*.js'], ['app', '*.php']] as [$dir, $pola]) {
        foreach (berkasDesain($dir, $pola) as $nama => $isi) {
            // Pengecualian tunggal: emas beranda publik mengikuti website induk (D-250); isolasinya dijaga PortalPublikDesainTest.
            if (preg_match($lama, str_replace('--nq-pb-gold: #D4AF37;', '', $isi))) {
                $pelanggar[] = "$dir/$nama";
            }
        }
    }

    expect($pelanggar)->toBe([]);
});

it('template PDF hanya memakai palet cetak D-115', function () {
    $boleh = ['161A19', '5A6863', '0B5D4B', 'C9A227', 'DDE5E1', 'F3F5F4', 'E3F1EC', '22C55E', '0E1A16', '166534', 'B91C1C', '1E40AF', 'FFFFFF', 'EBF3F0', 'F8FAF9', 'CBD5D1', // tiga terakhir: tabel dokumen 12D-1 (D-172)
        '073D31', 'FBF8EF']; // kartu santri (D-231)
    $asing = [];
    foreach (berkasDesain('resources/views/dokumen', '*.blade.php') as $nama => $isi) {
        preg_match_all('/#([0-9a-f]{6}|[0-9a-f]{3})\b/i', $isi, $m);
        foreach ($m[1] as $hex) {
            if (! in_array(strtoupper($hex), $boleh, true)) {
                $asing[] = "$nama: #$hex";
            }
        }
    }

    expect($asing)->toBe([]);
});

it('raport tahfidz menandai juz penuh dengan zamrud cerah bertinta gelap + ✓, bukan emas', function () {
    $isi = file_get_contents(resource_path('views/dokumen/raport-tahfidz.blade.php'));

    expect($isi)->toContain('background: #22C55E; color: #0E1A16')
        ->toContain('✓')
        ->not->toContain('#D4AF37');
});

it('--on-warn (putih) tidak dipakai sebagai warna teks di luar amber solid', function () {
    $pelanggar = [];
    foreach ([...berkasDesain('resources/css', '*.css'), ...berkasDesain('resources/views', '*.blade.php')] as $nama => $isi) {
        // Setiap deklarasi `color: var(--on-warn)` harus berada dalam aturan yang latarnya amber solid.
        preg_match_all('/\{[^{}]*color:\s*var\(--on-warn\)[^{}]*\}|style="[^"]*color:\s*var\(--on-warn\)[^"]*"/', $isi, $m);
        foreach ($m[0] as $aturan) {
            if (! preg_match('/background(-color)?:\s*var\(--status-warn\)/', $aturan)) {
                $pelanggar[] = $nama;
            }
        }
    }

    expect($pelanggar)->toBe([]);
});

it('halaman operasional kustom memakai kelas bento tanpa HEX inline', function (string $view) {
    $isi = file_get_contents(resource_path("views/filament/pages/$view.blade.php"));

    expect($isi)->toContain('nq-op')
        ->toContain('nq-op-tabel')
        ->not->toMatch('/#[0-9a-f]{3,6}\b/i');
})->with(['jadwal-kelas', 'kenaikan-kelas', 'pusat-impor-laporan']);

it('portal memakai kerangka header gelap melengkung, dan kapsul portal hanya tampil bila diberi item', function () {
    // Sejak Tahap 12A (D-132) tamu portal masuk lewat halaman tunggal /admin/login.
    $this->get('/portal')->assertRedirect(route('filament.admin.auth.login'));
    $this->get('/portal/masuk')->assertRedirect(route('filament.admin.auth.login'));

    $kosong = Blade::render('<x-nq.portal-navbawah :item="[]" />');
    $isi = Blade::render('<x-nq.portal-navbawah :item="$i" />', ['i' => [
        ['label' => 'Beranda', 'url' => '/portal', 'ikon' => 'beranda', 'aktif' => true],
        ['label' => 'Nilai', 'url' => '/portal/nilai', 'ikon' => 'nilai', 'aktif' => false],
    ]]);

    expect(trim($kosong))->toBe('')
        ->and($isi)->toContain('nq-portal-nav')
        ->and(substr_count($isi, 'aria-current="page"'))->toBe(1);
});
