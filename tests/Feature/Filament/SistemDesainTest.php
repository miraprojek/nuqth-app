<?php

use App\Filament\Pages\AbsenKelas;
use App\Filament\Resources\Santri\Pages\ListSantri;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\TabGrup;
use App\Http\Middleware\AutentikasiPerangkat;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Filament\Pages\Dashboard;
use Filament\Support\Colors\Color;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

// Sinkronisasi Sistem Desain (SPEC v1.3 §15A, §15A.8, Lampiran A; palet senada nuqth.id D-252). Hanya tampilan, tanpa perilaku bisnis.

it('panel memakai token Zamrud, rel ikon ringkas, tema Vite, dan dark mode mati', function () {
    $panel = Filament::getPanel('admin');

    expect($panel->getColors()['primary'][600])->toBe(Color::convertToOklch('#0D5C58'))
        ->and($panel->hasDarkMode())->toBeFalse()
        ->and($panel->getViteTheme())->toBe('resources/css/filament/admin/theme.css')
        ->and($panel->isSidebarCollapsibleOnDesktop())->toBeTrue()
        ->and($panel->getCollapsedSidebarWidth())->toBe('5.5rem');
});

it('setiap menu berada di salah satu grup navigasi resmi, dan setiap grup punya ikon rel', function () {
    $this->actingAs(admin());
    $panel = Filament::getPanel('admin');
    Filament::setCurrentPanel($panel);

    $tanpaGrup = collect([...$panel->getPages(), ...$panel->getResources()])
        ->reject(fn (string $kelas): bool => is_a($kelas, Dashboard::class, true) || ! $kelas::shouldRegisterNavigation())
        ->reject(fn (string $kelas): bool => $kelas::getNavigationGroup() instanceof GrupNavigasi)
        ->values()
        ->all();

    expect($tanpaGrup)->toBe([])
        ->and(collect(GrupNavigasi::untukPanel())->keys()->all())->toBe(['Akademik', 'Pembinaan', 'Keuangan', 'Sdm', 'Sistem'])
        ->and(collect(GrupNavigasi::untukPanel())->every(fn (NavigationGroup $g): bool => $g->getIcon() !== null))->toBeTrue();
});

it('label grup Pembinaan mengikuti istilah dari pengaturan', function () {
    expect(GrupNavigasi::Pembinaan->label())->toBe('Pembinaan '.istilah('santri'))
        ->and(GrupNavigasi::dariLabel(GrupNavigasi::Pembinaan->label()))->toBe(GrupNavigasi::Pembinaan);
});

it('menampilkan tab pil grup di topbar untuk admin (Ringkasan + grup Keuangan)', function () {
    hariUji();
    masukSebagai(admin());

    $this->get('/admin')->assertOk()
        ->assertSee('nq-tab-grup', false)
        ->assertSee('data-grup="Keuangan"', false)
        ->assertSee('data-grup="Ringkasan"', false);
});

it('tidak menampilkan tab grup yang tidak punya menu boleh diakses (ustadz tanpa Keuangan)', function () {
    hariUji();
    $k = kelasAbsen(2);
    masukSebagai($k['ustadz']->user);

    $this->get('/admin')->assertOk()
        ->assertSee('data-grup="Ringkasan"', false)
        ->assertSee('data-grup="Akademik"', false)
        ->assertDontSee('data-grup="Keuangan"', false);

    expect(collect(TabGrup::daftar())->pluck('grup')->first())->toBe('Ringkasan');
});

it('menampilkan tombol Panduan & Contoh di Absen Kelas (terhubung ke pil topbar); halaman tanpa konten tetap punya Pemandu & Tur tanpa tab Panduan', function () {
    hariUji();
    $k = kelasAbsen(2);
    masukSebagai($k['ustadz']->user);

    $this->get(AbsenKelas::getUrl(['jadwal' => $k['jadwal']->id]))
        ->assertOk()
        ->assertSee('nq-panduan-tombol', false)
        ->assertSee('data-nq-panduan', false)
        ->assertSee('nq-panduan-pil', false)
        ->assertSee('Tandai Semua Hadir');

    // Fase 12 (D-130): slide-over selalu ada (Tanya Pemandu AI · Tur); tab Panduan hanya bila kontennya ada.
    // Semua halaman menu punya panduan (D-248), jadi contohnya halaman profil, yang bukan halaman menu.
    $this->get('/admin/rekap-bolos')->assertOk()->assertSee('nq-panduan-tab-panduan', false);
    $this->get('/admin/profile')->assertOk()->assertSee('data-nq-panduan', false)->assertSee('Tanya Pemandu AI')
        ->assertDontSee('nq-panduan-tab-panduan', false);
});

it('menampilkan navigasi bawah untuk ustadz, tetapi tidak di layar fokus Absen Kelas', function () {
    hariUji();
    $k = kelasAbsen(2);
    masukSebagai($k['ustadz']->user);

    $this->get('/admin/absen')->assertOk()->assertSee('nq-navbawah', false)->assertSee('Ringkasan')->assertSee('Absensi');
    $this->get(AbsenKelas::getUrl(['jadwal' => $k['jadwal']->id]))->assertOk()->assertDontSee('nq-navbawah', false);
});

it('admin yang tidak membuka Absen Saya mendapat navigasi bawah cadangan (Ringkasan, Cari, Notifikasi, Menu)', function () {
    $this->actingAs(pengguna('mudir', [unit()], ['app_authentication_secret' => 'JBSWY3DPEHPK3PXP']));

    $this->get('/admin')->assertOk()
        ->assertSee('nq-navbawah', false)
        ->assertSee('data-nq-navbawah="cari"', false)
        ->assertSee('data-nq-navbawah="notifikasi"', false)
        ->assertSee('data-nq-navbawah="menu"', false)
        ->assertDontSee('Absensi</span>', false);
});

it('beranda Ringkasan memuat sapaan & penanda header HP tanpa menghilangkan aksi Muat ulang', function () {
    hariUji();
    masukSebagai(admin());

    $this->get('/admin')->assertOk()
        ->assertSee('Ahlan wa Sahlan')
        ->assertSee('data-nq-beranda', false)
        ->assertSee('Muat ulang')
        ->assertSee('Perbarui skor')
        ->assertSee('nq-akses', false);
});

it('menampilkan empty state dengan aksi Impor Data Santri saat data santri kosong', function () {
    $this->actingAs(admin());

    Livewire::test(ListSantri::class)
        ->assertSee('Belum ada data santri')
        ->assertSee('Impor Data Santri');
});

it('layar kiosk memakai tampilan Showcase gelap dengan latar kanvas, panel umpan balik scan, dan penanda kesiapan', function () {
    ['token' => $token] = perangkatUji('kiosk', 'harian');

    $this->withCookie(AutentikasiPerangkat::COOKIE, $token)->get('/kiosk')
        ->assertOk()
        ->assertSee('Mulai kiosk')
        ->assertSee('nq-k-hasil', false)
        ->assertSee('Kartu RFID')
        ->assertSee('Kamera')
        ->assertSee('<meta name="theme-color" content="#062B28">', false)
        ->assertSee('data-nq-latar', false)
        ->assertDontSee('#D4AF37', false);
});

it('tokens.css memuat semua token wajib §15A.7 (palet senada nuqth.id, D-252)', function () {
    $css = (string) file_get_contents(resource_path('css/tokens.css'));

    foreach ([
        '--nq-pb-teal: #0D5C58', '--nq-pb-emerald: #004D40', '--nq-pb-ink: #062B28', '--nq-pb-ivory: #FAF9F6', '--nq-pb-gold: #D4AF37', '--nq-pb-gold-teks: #F0D27A',
        '--nuqth-primary: var(--nq-pb-teal)', '--nuqth-primary-hover: var(--nq-pb-emerald)', '--nuqth-primary-bright: #2A8A7F', '--nuqth-primary-soft: #E3EFEC',
        '--nuqth-canvas: var(--nq-pb-ivory)', '--nuqth-surface: #FFFFFF', '--nuqth-surface-2: #F5F3EC', '--nuqth-border: #E7E1D3',
        '--nuqth-ink: var(--nq-pb-ink)', '--nuqth-ink-muted: #4F635F', '--nq-obsidian: var(--nq-pb-ink)',
        '--nq-zamrud-cerah: #22C55E', '--on-cerah: #0E1A16', '--nq-sorot-kaca:',
        '--nuqth-gold: var(--nq-pb-gold)', '--nuqth-gold-warm: var(--nq-pb-gold-teks)', '--nuqth-gold-soft: #FBF5E3',
        '--status-ok: #15803D', '--status-warn: #B45309', '--status-danger: #B91C1C', '--status-info: #1D4ED8',
        '--nq-sc-bg: var(--nq-pb-ink)', '--nq-sc-primary: var(--nq-pb-gold-teks)', '--nq-nav-aktif: var(--nq-pb-teal)',
        '--on-gold: var(--nq-pb-ink)', '--on-warn: #FFFFFF', 'prefers-reduced-motion', 'tabular-nums',
    ] as $token) {
        expect($css)->toContain($token);
    }
});

it('CSS dan JS tidak lagi memuat hijau mint palet lama (D-252)', function () {
    foreach (File::allFiles([resource_path('css'), resource_path('js')]) as $berkas) {
        expect($berkas->getContents())->not->toMatch('/#3CC6A0|#5AD3B1|60[ ,]+198[ ,]+160/i', $berkas->getRelativePathname());
    }
});
