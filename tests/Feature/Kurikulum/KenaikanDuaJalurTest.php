<?php

use App\Actions\Akademik\KenaikanDuaJalur;
use App\Actions\Akademik\KenaikanKelasMassal;
use App\Enums\ProgramTmi;
use App\Enums\StatusSantri;
use App\Filament\Pages\KenaikanKelas;
use App\Models\Kelas;
use App\Models\KelasSantri;
use App\Models\Santri;
use App\Support\Akademik\AnggotaRombel;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/* Tahap 12B (e): kenaikan 1 Int → 3 Int → 6 Int bersama 10 → 11 → 12, serentak maupun terpisah. */

/** @return array<string, mixed> */
function duaTahunUji(): array
{
    $d = duaJalurUji();
    $ta = [];

    foreach (['2027/2028', '2028/2029'] as $nama) {
        $ta[$nama] = ['tmi' => taAktif($d['tmi'], $nama, false), 'smk' => taAktif($d['smk'], $nama, false)];
    }

    $d['int3'] = kelasUji($d['tmi'], $ta['2027/2028']['tmi'], '3 Int A', 3, ['program' => ProgramTmi::Intensif]);
    $d['int6'] = kelasUji($d['tmi'], $ta['2028/2029']['tmi'], '6 Int A', 6, ['program' => ProgramTmi::Intensif]);
    $d['xi'] = kelasUji($d['smk'], $ta['2027/2028']['smk'], 'XI TKJ 1', 11);
    $d['xii'] = kelasUji($d['smk'], $ta['2028/2029']['smk'], 'XII TKJ 1', 12);
    $d['santri'] = santriUji($d['tmi'], $d['intensif']);
    KelasSantri::query()->create(['kelas_id' => $d['formal']->id, 'santri_id' => $d['santri']->id, 'tahun_ajaran_id' => $d['formal']->tahun_ajaran_id, 'status' => 'aktif', 'mulai' => '2026-07-13']);

    return $d;
}

function prosesNaik(Kelas $asal, Santri $s, ?Kelas $tujuan, string $aksi = 'naik'): array
{
    return ['kelas_asal_id' => $asal->id, 'items' => [['santri_id' => $s->id, 'aksi' => $aksi, 'kelas_tujuan_id' => $tujuan?->id]]];
}

it('menaikkan dua jalur serentak: 1 Int → 3 Int → 6 Int bersama X → XI → XII', function () {
    $d = duaTahunUji();
    $s = $d['santri'];

    jalankan(KenaikanDuaJalur::class, admin(), ['proses' => [prosesNaik($d['intensif'], $s, $d['int3']), prosesNaik($d['formal'], $s, $d['xi'])]]);
    expect(AnggotaRombel::kelasIds($s->refresh()))->toBe([$d['int3']->id, $d['xi']->id]);

    jalankan(KenaikanDuaJalur::class, admin(), ['proses' => [prosesNaik($d['int3'], $s, $d['int6']), prosesNaik($d['xi'], $s, $d['xii'])]]);
    expect(AnggotaRombel::kelasIds($s->refresh()))->toBe([$d['int6']->id, $d['xii']->id])
        ->and($s->kelas_id)->toBe($d['int6']->id);
});

it('menaikkan satu jalur saja tanpa menyentuh jalur lain, dan lulus satu jalur tidak meluluskan santri', function () {
    $d = duaTahunUji();
    $s = $d['santri'];

    jalankan(KenaikanKelasMassal::class, admin(), prosesNaik($d['formal'], $s, $d['xi']));
    expect(AnggotaRombel::kelasIds($s->refresh()))->toBe([$d['intensif']->id, $d['xi']->id]);

    jalankan(KenaikanKelasMassal::class, admin(), prosesNaik($d['intensif'], $s, null, 'lulus'));
    expect($s->refresh())->status->toBe(StatusSantri::Aktif)->kelas_id->toBe($d['xi']->id);

    jalankan(KenaikanKelasMassal::class, admin(), prosesNaik($d['xi'], $s, null, 'lulus'));
    expect($s->refresh())->status->toBe(StatusSantri::Lulus)->kelas_id->toBeNull();
});

it('menolak loncatan Intensif, tujuan beda jalur, dan membatalkan kedua jalur bila salah satu gagal', function () {
    $d = duaTahunUji();
    $s = $d['santri'];

    expect(fn () => jalankan(KenaikanKelasMassal::class, admin(), prosesNaik($d['intensif'], $s, $d['int6'])))->toThrow(ValidationException::class)
        ->and(fn () => jalankan(KenaikanKelasMassal::class, admin(), prosesNaik($d['intensif'], $s, $d['xi'])))->toThrow(ValidationException::class);

    try {
        jalankan(KenaikanDuaJalur::class, admin(), ['proses' => [prosesNaik($d['intensif'], $s, $d['int3']), prosesNaik($d['formal'], $s, $d['int3'])]]);
        $this->fail('Seharusnya ditolak.');
    } catch (ValidationException $e) {
        expect(array_key_first($e->errors()))->toStartWith('proses.1.');
    }

    expect(AnggotaRombel::kelasIds($s->refresh()))->toBe([$d['intensif']->id, $d['formal']->id]);
});

it('halaman Kenaikan Kelas menyarankan dan memproses dua jalur sekaligus', function () {
    $d = duaTahunUji();
    $s = $d['santri'];
    masukSebagai(admin());

    Livewire::test(KenaikanKelas::class, ['kelasAsal' => $d['intensif']->id])
        ->set('kelasAsal', $d['intensif']->id)
        ->assertSet("items.{$s->id}.kelas_tujuan_id", $d['int3']->id)
        ->set('duaJalur', true)
        ->assertSet("itemsLain.{$s->id}.kelas_asal_id", $d['formal']->id)
        ->assertSet("itemsLain.{$s->id}.kelas_tujuan_id", $d['xi']->id)
        ->assertSee('X TKJ 1')
        ->callAction('pratinjau')
        ->assertSet('galat', [])
        ->callAction('proses')
        ->assertSet('galat', []);

    expect(AnggotaRombel::kelasIds($s->refresh()))->toBe([$d['int3']->id, $d['xi']->id]);
});
