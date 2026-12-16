<?php

use App\Filament\Pages\Ringkasan;
use App\Queries\Dasbor\RingkasanDasbor;
use Illuminate\Support\Facades\Cache;

/*
| Dasbor "Ringkasan" per peran (SPEC §8.1): isi dijaga izin, angka dari cache 5 menit per pengguna.
*/

it('menampilkan dasbor admin dengan penanda kerja, skor kesehatan, kartu angka, dan grafik', function () {
    hariUji('2026-12-14 09:00:00');
    $k = kelasAbsen(3);
    masukSebagai(admin());

    $this->get('/admin')->assertOk()
        ->assertSee('Yang Perlu Anda Kerjakan')
        ->assertSee('Skor Kesehatan Pondok')
        ->assertSee('Kelas sudah diabsen')
        ->assertSee('Kehadiran 14 hari terakhir')
        ->assertSee('Rapor Pondok');

    expect(Ringkasan::getUrl())->toEndWith('/admin');
});

it('menyimpan data dasbor di cache per pengguna dan Muat ulang menghapusnya', function () {
    hariUji('2026-12-14 09:00:00');
    $user = masukSebagai(admin());

    $this->get('/admin')->assertOk();
    $kunci = 'dasbor:'.$user->id.':2026-12-14';
    expect(Cache::has($kunci))->toBeTrue();

    RingkasanDasbor::lupakan($user);
    expect(Cache::has($kunci))->toBeFalse();
});

it('ustadz melihat sesi mengajarnya, tanpa skor kesehatan dan tanpa kartu keuangan', function () {
    hariUji('2026-12-14 08:00:00');
    $k = kelasAbsen(2);
    masukSebagai($k['ustadz']->user);

    $this->get('/admin')->assertOk()
        ->assertSee('Mengajar hari ini')
        ->assertSee('Yang Perlu Anda Kerjakan')
        ->assertDontSee('Skor Kesehatan Pondok')
        ->assertDontSee('Keuangan hari ini');
});

it('bendahara melihat ringkasan keuangan, tanpa sesi mengajar', function () {
    hariUji('2026-12-14 09:00:00');
    $unit = unit();
    masukSebagai(pengguna('bendahara', [$unit]));

    $this->get('/admin')->assertOk()
        ->assertSee('Keuangan hari ini')
        ->assertSee('Piutang lewat jatuh tempo')
        ->assertDontSee('Mengajar hari ini')
        ->assertDontSee('Skor Kesehatan Pondok');
});

it('membuka Rapor Pondok & Kesiapan Data untuk pemegang mutu.view, menolak ustadz', function () {
    hariUji('2026-12-14 09:00:00');
    $k = kelasAbsen(2);
    masukSebagai(admin());

    $this->get('/admin/mutu/rapor-pondok')->assertOk()->assertSee('Hasil belajar')->assertSee('Syarat data')->assertSee('Perbarui');
    $this->get('/admin/mutu/kesiapan-data')->assertOk()->assertSee('Data kurang')->assertSee('Penyerapan lulusan');

    masukSebagai($k['ustadz']->user);
    expect($this->get('/admin/mutu/rapor-pondok')->status())->toBe(403)
        ->and($this->get('/admin/mutu/kesiapan-data')->status())->toBe(403);
});
