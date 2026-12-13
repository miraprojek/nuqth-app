<?php

use App\Support\Settings;

it('memakai default dari config', function () {
    expect(pengaturan('istilah.santri'))->toBe('Santri')
        ->and(istilah('ustadz'))->toBe('Ustadz')
        ->and(pengaturan('tidak.ada', 'cadangan'))->toBe('cadangan');
});

it('nilai tersimpan menimpa default dan istilah ikut berubah', function () {
    app(Settings::class)->set('istilah.santri', 'Siswa');

    expect(istilah('santri'))->toBe('Siswa')
        ->and(pengaturan('istilah.santri'))->toBe('Siswa');
});

it('menyimpan nilai bukan string sebagai JSON', function () {
    app(Settings::class)->set('contoh.daftar', ['a' => 1]);

    expect(pengaturan('contoh.daftar'))->toBe(['a' => 1]);
});
