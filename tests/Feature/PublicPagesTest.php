<?php

use App\Support\Settings;

it('menampilkan beranda publik dengan nama pondok dan istilah dari pengaturan', function () {
    app(Settings::class)->set('pondok.nama', 'PP Darul Uji');
    app(Settings::class)->set('istilah.santri', 'Siswa');

    $this->get('/')
        ->assertOk()
        ->assertSee('PP Darul Uji')
        ->assertSee('Portal Siswa');
});

it('menampilkan portal santri & wali', function () {
    $this->get('/portal')->assertOk()->assertSee('Portal Santri');
});
