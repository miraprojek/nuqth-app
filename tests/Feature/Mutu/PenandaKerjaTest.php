<?php

use App\Actions\Action;
use App\Actions\Sarpras\LaporKerusakan;
use App\Actions\Sarpras\TanganiKerusakan;
use App\Agent\Actor;
use App\Checkers\HasilKerja;
use App\Checkers\PenandaKerja;
use App\Checkers\WorkChecker;
use App\Enums\Lampu;
use App\Filament\Resources\LaporanKerusakan\LaporanKerusakanResource;
use App\Models\LaporanKerusakan;
use App\Models\Ruang;
use App\Models\Unit;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/*
| Mesin penanda kerja "lampu lalu lintas" (SPEC §8.3): setiap checker terdaftar dapat dihitung, cache per pengguna
| 5 menit, invalidasi lewat Action yang memicunya (event ActionBerhasil), dan badge sidebar tersembunyi saat 0.
*/

dataset('checker', fn () => array_map(fn (string $c): array => [$c], array_combine(
    array_map(fn (string $c): string => class_basename($c), PenandaKerja::CHECKER),
    PenandaKerja::CHECKER,
)));

/** Semua kunci Action yang ada di app/Actions (dipakai untuk memastikan pemicu checker tidak salah ketik). */
function semuaKunciAction(): array
{
    return collect(File::allFiles(app_path('Actions')))
        ->map(fn ($f): string => 'App\\Actions\\'.str_replace(['/', '.php'], ['\\', ''], $f->getRelativePathname()))
        ->filter(fn (string $c): bool => class_exists($c) && is_subclass_of($c, Action::class) && ! (new ReflectionClass($c))->isAbstract())
        ->map(fn (string $c): string => app($c)->key())
        ->values()->all();
}

it('setiap checker dapat dihitung, berkunci unik, dan pemicunya cocok dengan Action yang ada', function (string $kelas) {
    $admin = admin();
    /** @var WorkChecker $c */
    $c = app($kelas);
    $kunci = semuaKunciAction();

    expect($c->key())->not->toBe('')->and($c->title())->not->toBe('')
        ->and($c->berlakuUntuk(Actor::fromUser($admin)) ? $c->count(Actor::fromUser($admin)) : 0)->toBe(0);

    // Checker modul yang belum dibangun (mis. SPMB, Fase 10) tersembunyi dan Action pemicunya belum ada.
    foreach ($c->berlakuUntuk(Actor::fromUser($admin)) ? $c->pemicu() : [] as $awalan) {
        expect(collect($kunci)->contains(fn (string $k): bool => Str::startsWith($k, $awalan)))
            ->toBeTrue("Pemicu {$awalan} pada {$c->key()} tidak cocok dengan Action mana pun");
    }

    expect(HasilKerja::dari($c, 0)->lampu)->toBe(Lampu::Hijau)
        ->and(HasilKerja::dari($c, 2)->lampu)->toBe($c->severity());
})->with('checker');

it('kunci checker terdaftar unik', function () {
    $kunci = array_map(fn (string $c): string => app($c)->key(), PenandaKerja::CHECKER);

    expect($kunci)->toHaveCount(count(array_unique($kunci)));
});

function laporKerusakanUji(Unit $unit): LaporanKerusakan
{
    $ruang = Ruang::query()->firstOrCreate(['kode' => 'R101'], ['unit_id' => $unit->id, 'nama' => 'Kelas 7A', 'jenis' => 'kelas']);
    $r = jalankan(LaporKerusakan::class, admin(), ['ruang_id' => $ruang->id, 'mode' => 'biasa', 'pelapor_nama' => 'Admin', 'judul' => 'Lampu mati', 'uraian' => 'Lampu kelas mati total.']);
    expect($r->isOk())->toBeTrue($r->message);

    return LaporanKerusakan::query()->latest('id')->firstOrFail();
}

/** Salinan laporan yang masuk tanpa Action (tidak memicu invalidasi). */
function salinKerusakanDiam(LaporanKerusakan $lapor, int $n): void
{
    for ($i = 1; $i <= $n; $i++) {
        $lapor->replicate()->forceFill(['nomor' => $lapor->nomor.'-S'.$i])->saveQuietly();
    }
}

it('menyimpan hitungan per pengguna 5 menit dan melupakannya saat Action pemicu berhasil', function () {
    $unit = unit();
    $actor = Actor::fromUser(pengguna('wakil_sarpras', [$unit]));

    $lapor = laporKerusakanUji($unit);
    expect(app(PenandaKerja::class)->jumlah($actor, 'laporan_kerusakan'))->toBe(1);

    // Data yang masuk tanpa Action belum terlihat: hitungan diambil dari cache, bukan dihitung ulang.
    salinKerusakanDiam($lapor, 2);
    app()->forgetScopedInstances();
    expect(app(PenandaKerja::class)->jumlah($actor, 'laporan_kerusakan'))->toBe(1);

    // Action pemicu berhasil → listener ActionBerhasil menaikkan versi → hitung ulang: 2 salinan masih terbuka.
    $r = jalankan(TanganiKerusakan::class, admin(), ['laporan_kerusakan_id' => $lapor->id, 'aksi' => 'selesai', 'catatan' => 'Lampu diganti.']);
    expect($r->isOk())->toBeTrue($r->message);
    app()->forgetScopedInstances();
    expect(app(PenandaKerja::class)->jumlah($actor, 'laporan_kerusakan'))->toBe(2);

    // Cache kedaluwarsa setelah 5 menit walau tanpa invalidasi.
    salinKerusakanDiam(LaporanKerusakan::query()->whereKeyNot($lapor->id)->firstOrFail(), 1);
    $this->travel(PenandaKerja::TTL + 1)->seconds();
    app()->forgetScopedInstances();
    expect(app(PenandaKerja::class)->jumlah($actor, 'laporan_kerusakan'))->toBe(3);
});

it('lupakan() menaikkan versi sehingga semua pengguna menghitung ulang', function () {
    $unit = unit();
    $a = Actor::fromUser(pengguna('wakil_sarpras', [$unit]));
    $b = Actor::fromUser(pengguna('admin_unit', [$unit]));

    $lapor = laporKerusakanUji($unit);
    $penanda = app(PenandaKerja::class);
    expect($penanda->jumlah($a, 'laporan_kerusakan'))->toBe(1)
        ->and($penanda->jumlah($b, 'laporan_kerusakan'))->toBe(1);

    salinKerusakanDiam($lapor, 1);
    $penanda->lupakan('laporan_kerusakan');

    expect($penanda->jumlah($a, 'laporan_kerusakan'))->toBe(2)
        ->and($penanda->jumlah($b, 'laporan_kerusakan'))->toBe(2);
});

it('memetakan Action ke checker yang dipicunya berdasarkan awalan kunci', function () {
    $penanda = app(PenandaKerja::class);

    expect($penanda->lupakanUntukAction('sarpras.tangani_kerusakan'))->toContain('laporan_kerusakan')
        ->and($penanda->lupakanUntukAction('komunikasi.perpustakaan.pinjam_buku'))->toContain('buku_terlambat')
        ->and($penanda->lupakanUntukAction('tidak.ada.apa_apa'))->toBe([]);
});

it('menyembunyikan badge sidebar saat 0 dan menampilkannya saat ada pekerjaan', function () {
    $unit = unit();
    masukSebagai(pengguna('wakil_sarpras', [$unit]));

    expect(LaporanKerusakanResource::getNavigationBadge())->toBeNull();

    laporKerusakanUji($unit);
    app()->forgetScopedInstances();

    expect(LaporanKerusakanResource::getNavigationBadge())->toBe('1')
        ->and(LaporanKerusakanResource::getNavigationBadgeTooltip())->not->toBeNull();
});

it('lampu ringkas mengambil lampu terberat dari hasil yang ada pekerjaannya', function () {
    $c = fn (string $k, int $n, Lampu $l): HasilKerja => new HasilKerja($k, $k, $n, $n > 0 ? $l : Lampu::Hijau, null);

    expect(PenandaKerja::lampuRingkas([]))->toBe(Lampu::Hijau)
        ->and(PenandaKerja::lampuRingkas([$c('a', 0, Lampu::Merah), $c('b', 3, Lampu::Kuning)]))->toBe(Lampu::Kuning)
        ->and(PenandaKerja::lampuRingkas([$c('a', 1, Lampu::Merah), $c('b', 3, Lampu::Kuning)]))->toBe(Lampu::Merah);
});
