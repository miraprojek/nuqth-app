<?php

use App\Filament\Pages\RekapBolos;
use App\Filament\Resources\Pelanggaran\PelanggaranResource;
use App\Filament\Support\GrupNavigasi;
use App\Filament\Support\MenuPanel;
use App\Filament\Support\SubNavigasi;
use App\Filament\Support\TabGrup;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Dashboard;

// Menu panel berkelompok (D-230): peta sub-kelompok lengkap, izin dihormati, tanpa kepala kosong. Hanya tampilan.

/** @return list<class-string> kelas panel yang mendaftarkan menu (tanpa Ringkasan) */
function kelasBermenu(): array
{
    $panel = Filament::getPanel('admin');
    Filament::setCurrentPanel($panel);

    return collect([...$panel->getPages(), ...$panel->getResources()])
        ->reject(fn (string $k): bool => is_a($k, Dashboard::class, true) || ! $k::shouldRegisterNavigation())
        ->values()->all();
}

/** @return list<string> kelas yang tampil di menu pengguna aktif */
function kelasTampil(): array
{
    return collect(MenuPanel::pilar())->flatMap(fn (array $p): array => $p['sub'])->flatMap(fn (array $s): array => $s['item'])
        ->map(fn (NavigationItem $i): string => (string) $i->getKey())->sort()->values()->all();
}

it('memetakan setiap menu ke tepat satu sub-kelompok di pilar yang sama dengan grup navigasinya', function () {
    $this->actingAs(admin());
    $terdaftar = kelasBermenu();
    $peta = collect(SubNavigasi::cases())->flatMap(fn (SubNavigasi $s): array => $s->kelas());

    expect($peta->duplicates()->all())->toBe([])
        ->and(array_values(array_diff($terdaftar, $peta->all())))->toBe([])
        ->and($peta->diff($terdaftar)->values()->all())->toBe([]);

    foreach (SubNavigasi::cases() as $sub) {
        foreach ($sub->kelas() as $kelas) {
            expect($kelas::getNavigationGroup())->toBe($sub->pilar(), "{$kelas} di {$sub->name}");
        }
    }
});

it('peran terbatas melihat tepat menu yang boleh dibuka, tanpa pilar atau sub-kelompok kosong', function (string $peran) {
    masukSebagai(pengguna($peran, [unit()]));
    $pilar = collect(MenuPanel::pilar());
    $boleh = collect(kelasBermenu())->filter(fn (string $k): bool => $k::canAccess())->sort()->values()->all();

    expect(kelasTampil())->toBe($boleh)
        ->and($pilar->every(fn (array $p): bool => $p['sub'] !== [] && $p['jumlah'] > 0))->toBeTrue()
        ->and($pilar->flatMap(fn (array $p): array => $p['sub'])->every(fn (array $s): bool => $s['item'] !== []))->toBeTrue();

    // Pilar tanpa menu hilang dari rel DAN tab topbar.
    $punyaMenu = collect($boleh)->map(fn (string $k): string => $k::getNavigationGroup()->name)->unique();
    $harapan = collect(GrupNavigasi::cases())->map->name->filter(fn (string $n): bool => $punyaMenu->contains($n))->values()->all();
    $html = $this->get('/admin')->assertOk()->getContent();

    expect($pilar->pluck('kunci')->all())->toBe($harapan)
        ->and(collect(TabGrup::daftar())->pluck('grup')->all())->toBe(['Ringkasan', ...$harapan]);
    foreach (GrupNavigasi::cases() as $case) {
        $ada = in_array($case->name, $harapan, true);
        expect(str_contains($html, 'data-nq-rel="'.$case->name.'"'))->toBe($ada, "rel {$case->name}")
            ->and(str_contains($html, 'data-grup="'.$case->name.'"'))->toBe($ada, "tab {$case->name}");
    }
})->with(['ustadz', 'kasir_koperasi', 'musyrif', 'petugas_uks', 'admin_unit']);

it('ada peran uji yang benar-benar kehilangan satu pilar, supaya aturan pilar kosong teruji', function () {
    masukSebagai(pengguna('ustadz', [unit()]));

    expect(collect(MenuPanel::pilar())->pluck('kunci')->all())->not->toContain('Keuangan');
});

it('menu tetap tampil walau menu induk Filament-nya tidak boleh dibuka (Pelanggaran untuk musyrif)', function () {
    masukSebagai(pengguna('musyrif', [unit()]));

    expect(PelanggaranResource::canAccess())->toBeTrue()
        ->and(kelasTampil())->toContain(PelanggaranResource::class);
});

it('pilar bermenu sedikit terbuka semua, pilar besar hanya membuka dua kelompok pertama', function () {
    masukSebagai(pengguna('kasir_koperasi', [unit()]));
    $kasir = collect(MenuPanel::pilar());
    expect($kasir->where('jumlah', '<=', MenuPanel::BATAS_SEDIKIT))->not->toBeEmpty();
    $kasir->where('jumlah', '<=', MenuPanel::BATAS_SEDIKIT)
        ->each(fn (array $p) => expect(collect($p['sub'])->every('buka', true))->toBeTrue());

    masukSebagai(admin());
    $besar = collect(MenuPanel::pilar())->where('jumlah', '>', MenuPanel::BATAS_SEDIKIT);
    expect($besar)->toHaveCount(5);
    $besar->each(fn (array $p) => expect(collect($p['sub'])->pluck('buka')->all())
        ->toBe([true, true, ...array_fill(0, count($p['sub']) - 2, false)]));
});

it('di pilar besar hanya sub-kelompok halaman aktif yang terbuka dan ditandai', function () {
    masukSebagai(admin());
    $html = $this->get(RekapBolos::getUrl())->assertOk()->getContent();
    $akademik = collect(MenuPanel::pilar())->firstWhere('kunci', 'Akademik');

    expect($akademik['aktif'])->toBeTrue()
        ->and(collect($akademik['sub'])->where('buka', true)->pluck('kunci')->all())->toBe([SubNavigasi::KehadiranKbm->name])
        ->and(collect($akademik['sub'])->where('aktif', true)->pluck('kunci')->all())->toBe([SubNavigasi::KehadiranKbm->name])
        ->and(substr_count($html, 'data-nq-menu-aktif'))->toBe(1);
});

it('ringkasan badge = jumlah badge menu di dalamnya dengan warna paling genting', function () {
    $item = fn (?string $n, ?string $warna): NavigationItem => NavigationItem::make('x')->badge($n, color: $warna);

    expect(MenuPanel::ringkasBadge([$item('2', 'warning'), $item(null, null), $item('3', 'danger'), $item('1', 'info')]))->toBe([6, 'danger'])
        ->and(MenuPanel::ringkasBadge([$item('4', null)]))->toBe([4, 'primary'])
        ->and(MenuPanel::ringkasBadge([$item(null, 'danger')]))->toBe([0, 'primary']);
});

it('merender pencarian, buka semua, accordion, dan kunci localStorage per pengguna', function () {
    $user = masukSebagai(admin());

    $this->get('/admin')->assertOk()
        ->assertSee('placeholder="Cari menu…"', false)
        ->assertSee('Buka semua')
        ->assertSee('aria-expanded', false)
        ->assertSee('nq:menu:v1:'.$user->id, false)
        ->assertSee(SubNavigasi::GajiCutiReward->label());
});

it('label sub-kelompok mengikuti istilah santri dari pengaturan', function () {
    expect(SubNavigasi::TagihanSaldo->label())->toBe('Tagihan & Saldo '.istilah('santri'))
        ->and(SubNavigasi::Spmb->label())->toContain(istilah('santri'));
});
