<?php

use App\Filament\Pages\AbsenKelas;
use App\Filament\Resources\Santri\Pages\ListSantri;
use App\Filament\Support\GrupNavigasi;
use App\Http\Middleware\AutentikasiPerangkat;
use Filament\Facades\Filament;
use Filament\Pages\Dashboard;
use Filament\Support\Colors\Color;
use Livewire\Livewire;

// Sinkronisasi Sistem Desain (SPEC v1.2 §15A, §15A.8, Lampiran A). Hanya tampilan, tanpa perilaku bisnis.

it('panel memakai token Deep Toska, tema Vite, dan dark mode mati', function () {
    $panel = Filament::getPanel('admin');

    expect($panel->getColors()['primary'][600])->toBe(Color::convertToOklch('#006D63'))
        ->and($panel->hasDarkMode())->toBeFalse()
        ->and($panel->getViteTheme())->toBe('resources/css/filament/admin/theme.css')
        ->and($panel->isSidebarCollapsibleOnDesktop())->toBeTrue();
});

it('setiap menu berada di salah satu grup navigasi resmi', function () {
    $this->actingAs(admin());
    $panel = Filament::getPanel('admin');
    Filament::setCurrentPanel($panel);

    $tanpaGrup = collect([...$panel->getPages(), ...$panel->getResources()])
        ->reject(fn (string $kelas): bool => is_a($kelas, Dashboard::class, true) || ! $kelas::shouldRegisterNavigation())
        ->reject(fn (string $kelas): bool => $kelas::getNavigationGroup() instanceof GrupNavigasi)
        ->values()
        ->all();

    expect($tanpaGrup)->toBe([])
        ->and(collect(GrupNavigasi::untukPanel())->keys()->all())->toBe(['Akademik', 'Pembinaan', 'Keuangan', 'Sdm', 'Sistem']);
});

it('label grup Pembinaan mengikuti istilah dari pengaturan', function () {
    expect(GrupNavigasi::Pembinaan->label())->toBe('Pembinaan '.istilah('santri'));
});

it('menampilkan tombol Panduan & Contoh di Absen Kelas, dan tidak di halaman tanpa konten panduan', function () {
    hariUji();
    $k = kelasAbsen(2);
    masukSebagai($k['ustadz']->user);

    $this->get(AbsenKelas::getUrl(['jadwal' => $k['jadwal']->id]))
        ->assertOk()
        ->assertSee('nq-panduan-tombol', false)
        ->assertSee('Tandai Semua Hadir');

    $this->get('/admin/rekap-bolos')->assertOk()->assertDontSee('nq-panduan-tombol', false);
});

it('menampilkan navigasi bawah untuk ustadz, tetapi tidak di layar fokus Absen Kelas', function () {
    hariUji();
    $k = kelasAbsen(2);
    masukSebagai($k['ustadz']->user);

    $this->get('/admin/absen')->assertOk()->assertSee('nq-navbawah', false)->assertSee('Ringkasan');
    $this->get(AbsenKelas::getUrl(['jadwal' => $k['jadwal']->id]))->assertOk()->assertDontSee('nq-navbawah', false);
});

it('tidak menampilkan navigasi bawah untuk admin yang tidak membuka Absen Saya', function () {
    $this->actingAs(pengguna('mudir', [unit()], ['app_authentication_secret' => 'JBSWY3DPEHPK3PXP']));

    $this->get('/admin')->assertOk()->assertDontSee('nq-navbawah', false);
});

it('menampilkan empty state dengan aksi Impor Data Santri saat data santri kosong', function () {
    $this->actingAs(admin());

    Livewire::test(ListSantri::class)
        ->assertSee('Belum ada data santri')
        ->assertSee('Impor Data Santri');
});

it('layar kiosk memakai tampilan terang dengan panel umpan balik scan dan penanda kesiapan', function () {
    ['token' => $token] = perangkatUji('kiosk', 'harian');

    $this->withCookie(AutentikasiPerangkat::COOKIE, $token)->get('/kiosk')
        ->assertOk()
        ->assertSee('Mulai kiosk')
        ->assertSee('nq-k-hasil', false)
        ->assertSee('Kartu RFID')
        ->assertSee('Kamera')
        ->assertSee('#006D63', false);
});

it('tokens.css memuat semua token wajib §15A.7', function () {
    $css = (string) file_get_contents(resource_path('css/tokens.css'));

    foreach ([
        '--nuqth-primary: #006D63', '--nuqth-primary-hover: #00574F', '--nuqth-primary-bright: #14A094', '--nuqth-primary-soft: #E5F6F4',
        '--nuqth-canvas: #F9FBFB', '--nuqth-surface: #FFFFFF', '--nuqth-border: #D9EAE7', '--nuqth-ink: #0B2824', '--nuqth-ink-muted: #476561',
        '--nuqth-gold: #D4AF37', '--nuqth-gold-warm: #F4C447', '--nuqth-gold-soft: #FDF8E6',
        '--status-ok: #15803D', '--status-warn: #D97706', '--status-danger: #DC2626', '--status-info: #0284C7',
        '--on-gold: var(--nuqth-ink)', 'prefers-reduced-motion', 'tabular-nums',
    ] as $token) {
        expect($css)->toContain($token);
    }
});
