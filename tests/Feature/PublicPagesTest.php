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

it('portal santri & wali meminta masuk lebih dulu', function () {
    $this->get('/portal')->assertRedirect(route('filament.admin.auth.login'));
    $this->get('/portal/masuk')->assertRedirect(route('filament.admin.auth.login'));
    $this->get('/admin/login')->assertOk()->assertSee('Email / NISN / NIP / No. HP');
});
