<?php

use App\Enums\RumpunMapel;
use App\Enums\TipeRombel;
use App\Filament\Pages\InputNilai;
use App\Filament\Pages\JadwalKelas;
use App\Filament\Resources\Kelas\Pages\ListKelas;
use App\Filament\Resources\Santri\Pages\ViewSantri;
use App\Models\KelasSantri;
use App\Models\MapelKelas;
use App\Support\Akademik\KonteksRombel;
use Livewire\Livewire;

/* Tahap 12B (b): label rombel, wali kelas, dan peserta mengikuti rumpun mapel yang dipilih. */

/** Dua santri 4 TMI A (satu di antaranya juga di X TKJ 1) dan satu siswa formal murni. */
function konteksUji(): array
{
    $d = duaJalurUji();
    $d['waliPondok'] = ustadzUji($d['tmi'], 'Ust. Wali Pondok');
    $d['waliFormal'] = ustadzUji($d['smk'], 'Bu Wali Formal');
    $d['biasa']->update(['wali_kelas_id' => $d['waliPondok']->id]);
    $d['formal']->update(['wali_kelas_id' => $d['waliFormal']->id]);
    $d['ganda'] = santriUji($d['tmi'], $d['biasa'], ['nama' => 'Ahmad Ganda']);
    $d['pondokSaja'] = santriUji($d['tmi'], $d['biasa'], ['nama' => 'Budi Pondok']);
    $d['murni'] = santriUji($d['smk'], $d['formal'], ['nama' => 'Cici Formal']);
    KelasSantri::query()->create(['kelas_id' => $d['formal']->id, 'santri_id' => $d['ganda']->id, 'tahun_ajaran_id' => $d['formal']->tahun_ajaran_id, 'status' => 'aktif', 'mulai' => '2026-07-13']);
    $d['nahwu'] = mapelRumpun($d['tmi'], RumpunMapel::KepesantrenanTmi, 'NHW');
    $d['mtk'] = mapelRumpun($d['smk'], RumpunMapel::UmumTerintegrasi, 'MTK');
    $d['guru'] = ustadzUji($d['tmi'], 'Ust. Nahwu');
    $d['mkNahwu'] = MapelKelas::query()->create(['kelas_id' => $d['biasa']->id, 'mapel_id' => $d['nahwu']->id, 'pegawai_id' => $d['guru']->id, 'jam_per_minggu' => 2]);
    $d['mkMtk'] = MapelKelas::query()->create(['kelas_id' => $d['formal']->id, 'mapel_id' => $d['mtk']->id, 'pegawai_id' => $d['waliFormal']->id, 'jam_per_minggu' => 4]);

    return $d;
}

it('mengubah label, wali, dan peserta saat mapel berganti rumpun', function () {
    $d = konteksUji();

    $pondok = KonteksRombel::untukSantri($d['ganda'], $d['nahwu']);
    $formal = KonteksRombel::untukSantri($d['ganda'], $d['mtk']);

    expect($pondok['kelas']->nama)->toBe('4 TMI A')
        ->and($pondok['tipe'])->toBe(TipeRombel::PondokTmi)
        ->and($pondok['wali'])->toBe('Ust. Wali Pondok')
        ->and(array_column($pondok['peserta'], 'nama'))->toBe(['Ahmad Ganda', 'Budi Pondok'])
        ->and($formal['kelas']->nama)->toBe('X TKJ 1')
        ->and($formal['wali'])->toBe('Bu Wali Formal')
        ->and(array_column($formal['peserta'], 'nama'))->toBe(['Ahmad Ganda', 'Cici Formal'])
        // Siswa formal murni tidak punya konteks untuk mapel kepesantrenan.
        ->and(KonteksRombel::untukSantri($d['murni'], $d['nahwu']))->toBeNull();
});

it('halaman Input Nilai menampilkan rombel sesuai mapel yang dipilih', function () {
    $d = konteksUji();
    masukSebagai(admin());

    Livewire::test(InputNilai::class)
        ->set('mapelKelasId', $d['mkNahwu']->id)
        ->assertSee('Ust. Wali Pondok')->assertSee('4 TMI A')->assertDontSee('Bu Wali Formal')
        ->set('mapelKelasId', $d['mkMtk']->id)
        ->assertSee('Bu Wali Formal')->assertDontSee('Ust. Wali Pondok')
        ->set('jalur', 'pondok_tmi')
        ->assertSet('mapelKelasId', null)
        ->assertDontSee('X TKJ 1');
});

it('guru TMI secara bawaan hanya melihat rombel rumpun yang diampunya', function () {
    $d = konteksUji();
    $user = masukSebagai($d['guru']->user);

    expect(KonteksRombel::rumpunGuru($user))->toBe([RumpunMapel::KepesantrenanTmi])
        ->and(KonteksRombel::tipeBawaan($user))->toBe(TipeRombel::PondokTmi)
        ->and(InputNilai::pilihan())->toHaveKey('4 TMI A')->not->toHaveKey('X TKJ 1');

    // Mengampu dua jalur: tidak ada filter bawaan.
    MapelKelas::query()->create(['kelas_id' => $d['formal']->id, 'mapel_id' => mapelRumpun($d['smk'], RumpunMapel::UmumTerintegrasi, 'BIN')->id, 'pegawai_id' => $d['guru']->id, 'jam_per_minggu' => 2]);
    expect(KonteksRombel::tipeBawaan($user))->toBeNull();
});

it('daftar kelas tersaring menurut mapel dan jalur, profil santri menampilkan dua identitas', function () {
    $d = konteksUji();
    masukSebagai(admin());

    Livewire::test(ListKelas::class)
        ->filterTable('mapel', $d['mtk']->id)
        ->assertCanSeeTableRecords([$d['formal']])->assertCanNotSeeTableRecords([$d['biasa'], $d['intensif']])
        ->resetTableFilters()
        ->filterTable('tipe_rombel', 'pondok_tmi')
        ->assertCanSeeTableRecords([$d['biasa'], $d['intensif']])->assertCanNotSeeTableRecords([$d['formal']]);

    Livewire::test(ViewSantri::class, ['record' => $d['ganda']->id])
        ->assertSee('Pondok / TMI')->assertSee('4 TMI A')->assertSee('Formal')->assertSee('X TKJ 1');
});

it('halaman jadwal guru memilih rombel rumpunnya lebih dulu', function () {
    $d = konteksUji();
    $user = pengguna('wakil_kurikulum', [$d['tmi'], $d['smk']]);
    $d['guru']->update(['user_id' => $user->id]);
    masukSebagai($user);

    Livewire::test(JadwalKelas::class)->assertSet('tipe', 'pondok_tmi')->assertSee('4 TMI A')->assertDontSee('X TKJ 1');
});
