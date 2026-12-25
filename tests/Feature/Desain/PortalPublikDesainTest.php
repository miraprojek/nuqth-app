<?php

/*
| Fase 10 M2 — penjaga desain Portal Publik sinematik (SPEC §15A v1.3, D-117): token Kabut Zamrud, gerak dihormati
| (prefers-reduced-motion), kursor kustom hanya untuk pointer halus, tanpa library berat, tanpa URL gambar eksternal,
| tanpa teks putih di atas Kuningan.
*/

function bacaPublik(string $path): string
{
    return (string) file_get_contents(base_path($path));
}

/** @return list<string> */
function berkasPublik(): array
{
    return [
        ...glob(base_path('resources/css/publik/*.css')) ?: [],
        ...glob(base_path('resources/js/publik/*.js')) ?: [],
        ...glob(base_path('resources/views/publik/*.blade.php')) ?: [],
        ...glob(base_path('resources/views/publik/partials/*.blade.php')) ?: [],
        base_path('resources/views/layouts/publik.blade.php'),
        base_path('resources/css/publik.css'),
        base_path('resources/js/publik.js'),
    ];
}

it('token kanvas Kabut Zamrud & gerak sinematik ada di tokens.css', function () {
    $token = bacaPublik('resources/css/tokens.css');

    foreach (['--nq-kabut-1: var(--nuqth-surface-2)', '--nq-kabut-2: color-mix(in srgb, var(--nuqth-surface-2) 50%, var(--nuqth-canvas))', '--nq-kabut-3: var(--nuqth-canvas)', '--nq-font-editorial', '--nq-dur-sapu: 1.25s', '--nq-dur-terbang: 900ms', '--nq-ease-inout-kubik', '--nq-navbar-tinggi: 74px'] as $t) {
        expect($token)->toContain($t);
    }
});

it('entri publik terdaftar di Vite dan memuat lembar gerak-reduksi', function () {
    $vite = bacaPublik('vite.config.js');
    $css = bacaPublik('resources/css/publik.css');

    expect($vite)->toContain("'resources/css/publik.css'")->toContain("'resources/js/publik.js'")
        ->and($css)->toContain('tokens.css')->toContain('gerak-reduksi.css')->toContain('gilda-display')
        ->and(bacaPublik('resources/css/publik/gerak-reduksi.css'))->toContain('prefers-reduced-motion: reduce')
        ->and(bacaPublik('resources/css/publik/kursor.css'))->toContain('(hover: hover) and (pointer: fine)')
        ->and(bacaPublik('resources/js/publik/index.js'))->toContain('prefers-reduced-motion');
});

it('foto terbang menutup lewat popstate dan selalu melepas kunci gulir', function () {
    $js = bacaPublik('resources/js/publik/terbang.js');

    expect($js)->toContain("addEventListener('popstate'")
        ->toContain('pushState')
        ->toContain("classList.remove('nq-kunci')")
        ->toContain('finally')
        ->toContain('900');
});

it('tanpa React/Framer Motion dan tanpa URL gambar eksternal', function () {
    $paket = (array) json_decode(bacaPublik('package.json'), true);
    $dep = array_keys([...(array) ($paket['dependencies'] ?? []), ...(array) ($paket['devDependencies'] ?? [])]);

    expect($dep)->not->toContain('react')->not->toContain('framer-motion');

    foreach (berkasPublik() as $berkas) {
        $isi = (string) file_get_contents($berkas);
        expect($isi)->not->toContain('higgs.ai', $berkas)
            ->and(preg_match('#(src|url)\(?=?["\']?https?://#i', $isi))->toBe(0, "URL eksternal di {$berkas}");
    }
    expect(bacaPublik('config/nuqth_publik.php'))->not->toMatch('#https?://#');
});

it('teks di atas Kuningan memakai tinta gelap, bukan putih', function () {
    foreach (glob(base_path('resources/css/publik/*.css')) ?: [] as $berkas) {
        // Setiap blok yang berlatar Kuningan tidak boleh berwarna teks putih.
        preg_match_all('/\{([^}]*)\}/', (string) file_get_contents($berkas), $blok);
        foreach ($blok[1] as $isi) {
            if (preg_match('/background(-color)?:\s*var\(--nuqth-gold(-warm)?\)|background(-color)?:\s*#(C9A227|E3C36A)/i', $isi)) {
                expect($isi)->not->toMatch('/(^|;|\s)color:\s*(#fff\b|#ffffff|white)/i', $berkas);
            }
        }
    }
});

it('palet website induk hanya dipakai beranda publik (D-250)', function () {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('css'), FilesystemIterator::SKIP_DOTS)) as $f) {
        if (! in_array($f->getFilename(), ['tokens.css', 'beranda.css'], true)) {
            expect((string) file_get_contents($f->getPathname()))->not->toContain('--nq-pb-', $f->getPathname());
        }
    }

    $css = bacaPublik('resources/css/publik/beranda.css');
    // Emas #D4AF37 hanya 3,7:1 di teal: teks & ikon emas wajib --nq-pb-gold-teks.
    expect(bacaPublik('resources/css/tokens.css'))->toContain('--nq-pb-teal: #0D5C58')->toContain('--nq-pb-gold-teks: #F0D27A')
        ->and(preg_match_all('/(?<!-)color:\s*var\(--nq-pb-gold\)/', $css))->toBe(1, 'hanya emblem (non-teks)');
});

it('animasi beranda tidak pernah menyembunyikan isi tanpa gerak atau tanpa JS (D-250)', function () {
    $css = bacaPublik('resources/css/publik/beranda.css');
    [$diam] = explode('@media (prefers-reduced-motion: no-preference)', $css);

    expect($diam)->not->toContain('animation')->not->toMatch('/opacity:\s*0\s*;/')
        ->and($css)->not->toContain('infinite')->not->toContain('.nq-js')
        ->and(strpos(bacaPublik('resources/js/publik/index.js'), 'pasangMunculKartu(reduksi)'))
        ->toBeLessThan(strpos(bacaPublik('resources/js/publik/index.js'), "classList.add('nq-js')"));
});

it('pergantian foto hero otomatis berhenti saat gerak dikurangi dan tidak terkunci oleh foto rusak (D-251)', function () {
    $js = bacaPublik('resources/js/publik/hero-foto.js');

    expect($js)->toContain('prefers-reduced-motion: reduce')->toContain('document.hidden')->toContain(':focus-within')
        ->and($js)->toMatch('/\.decode\(\)\.catch\(/')
        // Atribut hidden harus lepas sebelum decode(), kalau tidak foto lazy tidak pernah diunduh.
        ->and(strpos($js, '.hidden = false'))->toBeLessThan(strpos($js, '.decode()'))
        ->and(bacaPublik('resources/js/publik/index.js'))->toContain('pasangHeroFoto()');
});
