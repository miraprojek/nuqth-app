<?php

use App\Actions\Absensi\IsiJurnalMengajar;
use App\Actions\Kurikulum\SimpanSilabus;
use App\Actions\Sistem\UbahPengaturan;
use App\Agent\Actor;
use App\Enums\JalurKurikulum;
use App\Enums\RumpunMapel;
use App\Enums\Semester;
use App\Filament\Pages\CapaianKurikulum;
use App\Models\Silabus;
use App\Queries\Kurikulum\CapaianKurikulum as Kueri;
use Livewire\Livewire;

/* Tahap 12B, D-143: capaian silabus & pertemuan, lintas unit, aman terhadap pembagi kosong. */

beforeEach(fn () => hariUji());

function silabusUji(int $mapelId, string $jalur, int $tingkat, array $lain = []): Silabus
{
    $id = jalankan(SimpanSilabus::class, admin(), ['mapel_id' => $mapelId, 'tahun_ajaran' => '2026/2027', 'jalur' => $jalur, 'tingkat' => $tingkat,
        'butir' => array_map(fn (int $n): array => ['semester' => $n > 4 ? 2 : 1, 'materi' => "Butir {$n}"], range(1, 5)), ...$lain])->data['id'];

    return Silabus::query()->withoutGlobalScopes()->findOrFail($id);
}

it('menjumlahkan butir & pertemuan per kelompok untuk rombel lintas unit bertahun ajaran setara', function () {
    $d = duaJalurUji();
    [$umar, $ali] = [ustadzUji($d['tmi'], 'Ust. Umar'), ustadzUji($d['smk'], 'Ust. Ali')];
    $nahwu = mapelRumpun($d['tmi'], RumpunMapel::KepesantrenanTmi, 'NHW');
    $tkj = mapelRumpun($d['smk'], RumpunMapel::KejuruanFormal, 'TKJ');
    $slot = slotUji($d['biasa'], $nahwu, '07:00', '07:40', 1, $umar);
    slotUji($d['biasa'], $nahwu, '07:40', '08:20', 1, $umar);
    slotUji($d['formal'], $tkj, '09:00', '09:40', 1, $ali);
    $silabus = silabusUji($nahwu->id, 'biasa', 4);
    [$b1, $b2] = $silabus->butir->all();

    expect($d['biasa']->tahun_ajaran_id)->not->toBe($d['formal']->tahun_ajaran_id);

    jalankan(IsiJurnalMengajar::class, $umar->user, ['jadwal_id' => $slot->id, 'materi' => 'Materi A', 'butir_ids' => [$b1->id], 'ketercapaian' => 'tuntas']);
    hariUji('2026-12-21 08:00:00');
    jalankan(IsiJurnalMengajar::class, $umar->user, ['jadwal_id' => $slot->id, 'materi' => 'Materi B', 'butir_ids' => [$b1->id, $b2->id], 'ketercapaian' => 'sebagian']);

    $this->actingAs(admin());
    $r = app(Kueri::class)->ringkas('2026/2027', Semester::Ganjil);

    // Nahwu: 1 dari 4 butir tuntas, 1 sebagian; target 2 slot × 11 pekan. TKJ: silabus kosong, target 11.
    expect($r['total'])->toMatchArray(['butir' => 4, 'tuntas' => 1, 'sebagian' => 1, 'target' => 33, 'terlaksana' => 2, 'persen_butir' => 25, 'persen_pertemuan' => 6])
        ->and([$r['mapel_kelas'], $r['hishoh'], $r['pekan'], $r['rencana_disetujui']])->toBe([2, 3, 11, 0])
        ->and(array_column($r['jalur'], 'label'))->toBe(['TMI Biasa', 'Formal (Kurikulum Merdeka)'])
        ->and(array_column($r['guru'], 'persen_butir', 'label'))->toBe(['Ust. Ali' => null, 'Ust. Umar' => 25])
        ->and(array_column($r['rombel'], 'persen_pertemuan', 'label'))->toBe(['4 TMI A' => 9, 'X TKJ 1' => 0])
        ->and(app(Kueri::class)->ringkas('2026/2027', Semester::Genap)['total'])->toMatchArray(['butir' => 1, 'tuntas' => 0, 'terlaksana' => 0])
        ->and(app(Kueri::class)->ringkas('2026/2027', Semester::Ganjil, JalurKurikulum::Formal)['mapel_kelas'])->toBe(1)
        ->and(app(Kueri::class)->ringkas('2025/2026', Semester::Ganjil)['total']['persen_butir'])->toBeNull();

    // Guru hanya melihat mapelnya sendiri.
    masukSebagai($ali->user);
    Livewire::test(CapaianKurikulum::class)->assertSee('X TKJ 1')->assertDontSee('4 TMI A')->assertDontSee('Ust. Umar');
    masukSebagai(admin());
    Livewire::test(CapaianKurikulum::class)->assertSee('25%')->assertSee('1/4 butir')
        ->call('pilihRinci', 'mapel')->assertSee('Mapel NHW')
        ->call('pilihJalur', 'intensif')->assertSee('Belum ada mapel yang diajarkan');
});

it('menghitung target dari silabus, hishoh, atau slot jadwal tanpa pernah membagi dengan nol', function () {
    $d = duaJalurUji();
    $guru = ustadzUji($d['tmi']);
    [$a, $b, $c] = array_map(fn (string $k) => mapelRumpun($d['tmi'], RumpunMapel::KepesantrenanTmi, $k), ['AAA', 'BBB', 'CCC']);
    $mk = fn ($m) => $d['biasa']->mapelKelas()->create(['mapel_id' => $m->id, 'pegawai_id' => $guru->id, 'jam_per_minggu' => 1]);
    array_map($mk, [$a, $b, $c]); // tanpa slot jadwal sama sekali
    $this->actingAs(admin());

    // Tidak ada silabus, hishoh, atau jadwal: persen kosong, bukan galat.
    $r = app(Kueri::class)->ringkas('2026/2027', Semester::Ganjil);
    expect([$r['total']['target'], $r['total']['persen_pertemuan'], $r['total']['persen_butir']])->toBe([0, null, null]);
    masukSebagai(admin());
    Livewire::test(CapaianKurikulum::class)->assertSee('Target belum dapat dihitung')->assertSee('Silabus belum diisi');

    silabusUji($a->id, 'biasa', 4, ['target_pertemuan_ganjil' => 20, 'hishoh_per_pekan' => 3]);
    silabusUji($b->id, 'biasa', 4, ['hishoh_per_pekan' => 2]);
    jalankan(UbahPengaturan::class, Actor::system(), ['values' => ['kurikulum' => ['pekan_efektif' => 14]]]);

    expect(array_column(app(Kueri::class)->ringkas('2026/2027', Semester::Ganjil)['mapel'], 'target', 'label'))->toBe(['Mapel AAA' => 20, 'Mapel BBB' => 28, 'Mapel CCC' => 0])
        ->and(array_column(app(Kueri::class)->ringkas('2026/2027', Semester::Genap)['mapel'], 'target', 'label'))->toBe(['Mapel AAA' => 42, 'Mapel BBB' => 28, 'Mapel CCC' => 0])
        ->and(Kueri::persen(5, 0))->toBeNull()->and(Kueri::persen(30, 20))->toBe(100);
});
