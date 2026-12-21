<?php

use App\Enums\ProfilJam;
use App\Enums\RumpunMapel;
use App\Filament\Pages\JadwalKelas;
use App\Filament\Resources\Jadwal\JadwalResource;
use App\Models\Jadwal;
use App\Models\KelasSantri;
use App\Models\User;
use App\Queries\Akademik\JadwalGabungan;
use Livewire\Livewire;

/* Tahap 12B (c): tiga filter jadwal, urutan kronologis lintas unit, periode setara. */

function jadwalUji(): array
{
    hariUji();
    $d = duaJalurUji();
    $d['santri'] = santriUji($d['tmi'], $d['biasa'], ['nama' => 'Ahmad Ganda']);
    KelasSantri::query()->create(['kelas_id' => $d['formal']->id, 'santri_id' => $d['santri']->id, 'tahun_ajaran_id' => $d['formal']->tahun_ajaran_id, 'status' => 'aktif', 'mulai' => '2026-07-13']);
    // Sengaja tidak urut: pondok sore dibuat lebih dulu, formal pagi belakangan, lalu pondok subuh.
    slotUji($d['biasa'], mapelRumpun($d['tmi'], RumpunMapel::KepesantrenanTmi, 'NHW', ['nama' => 'An-Nahwu']), '14:00', '14:40');
    slotUji($d['formal'], mapelRumpun($d['smk'], RumpunMapel::UmumTerintegrasi, 'MTK', ['nama' => 'Matematika']), '07:30', '08:10');
    slotUji($d['formal'], mapelRumpun($d['smk'], RumpunMapel::KejuruanFormal, 'JAR', ['nama' => 'Jaringan Dasar']), '08:10', '08:50');
    slotUji($d['biasa'], mapelRumpun($d['tmi'], RumpunMapel::KepesantrenanTmi, 'THF', ['nama' => 'Tahfidz Subuh']), '05:15', '06:00');
    slotUji($d['formal'], mapelRumpun($d['smk'], RumpunMapel::UmumTerintegrasi, 'BIN', ['nama' => 'Bahasa Indonesia']), '07:30', '08:10', 2);

    return $d;
}

it('menyatukan dua jalur berurutan menurut jam nyata dan menyaringnya per jalur', function () {
    $d = jadwalUji();
    $q = app(JadwalGabungan::class);
    $nama = fn (array $j): array => array_map(fn (array $baris): array => array_column($baris, 'mapel'), $j);

    expect($nama($q->santri($d['santri'])))->toBe([1 => ['Tahfidz Subuh', 'Matematika', 'Jaringan Dasar', 'An-Nahwu'], 2 => ['Bahasa Indonesia']])
        ->and($nama($q->santri($d['santri'], 'pondok')))->toBe([1 => ['Tahfidz Subuh', 'An-Nahwu']])
        ->and($nama($q->santri($d['santri'], 'formal')))->toBe([1 => ['Matematika', 'Jaringan Dasar'], 2 => ['Bahasa Indonesia']])
        ->and($nama($q->kelas($d['formal'])))->toBe($nama($q->santri($d['santri'])))
        ->and($q->santri($d['santri'])[1][1])->rombel->toBe('X TKJ 1')->rumpun->toBe(RumpunMapel::UmumTerintegrasi)->mulai->toBe('07:30')
        ->and(JadwalGabungan::filter('ngawur'))->toBe('gabungan');
});

it('tidak mencampur rombel dari tahun ajaran yang tidak setara', function () {
    $d = jadwalUji();
    $d['formal']->tahunAjaran->update(['nama' => '2025/2026']);

    expect(array_merge(...array_values(app(JadwalGabungan::class)->santri($d['santri']))))->toHaveCount(2);
});

it('halaman jadwal admin menampilkan linimasa menurut segmen', function () {
    $d = jadwalUji();
    masukSebagai(admin());

    Livewire::test(JadwalKelas::class, ['kelas' => $d['biasa']->id])
        ->set('kelas', $d['biasa']->id)
        ->call('pilihTampilan', 'gabungan')
        ->assertSeeInOrder(['Tahfidz Subuh', 'Matematika', 'Jaringan Dasar', 'An-Nahwu'])
        ->call('pilihTampilan', 'formal')
        ->assertSee('Matematika')->assertDontSee('An-Nahwu')
        ->call('pilihTampilan', 'pondok')
        ->assertSee('An-Nahwu')->assertDontSee('Matematika')
        ->set('santri', $d['santri']->id)
        ->assertSee('An-Nahwu');
});

it('kisi & formulir jadwal memuat jam profil lain yang dipakai rombel', function () {
    $d = jadwalUji();
    $malam = jamUji($d['tmi'], 1, '19:30', '20:10', ProfilJam::Malam);
    $mk = $d['biasa']->mapelKelas()->firstOrFail();
    Jadwal::query()->create(['kelas_id' => $d['biasa']->id, 'mapel_kelas_id' => $mk->id, 'hari' => 3, 'jam_pelajaran_id' => $malam->id]);
    masukSebagai(admin());

    // Rombel berprofil pagi, tetapi pelajaran malamnya tidak boleh tersembunyi.
    Livewire::test(JadwalKelas::class, ['kelas' => $d['biasa']->id])->set('kelas', $d['biasa']->id)->assertSee('19.30');
    expect(array_key_last(JadwalResource::pilihanJam($d['biasa']->id)))->toBe($malam->id);
});

it('portal santri menampilkan jadwal gabungan, filter jalur, dan dua identitas rombel', function () {
    $d = jadwalUji();
    /** @var User $akun */
    $akun = pengguna('santri', [$d['tmi']]);
    $d['santri']->update(['user_id' => $akun->id]);
    $this->actingAs($akun);

    $this->get(route('portal.jadwal'))->assertOk()->assertSeeInOrder(['Tahfidz Subuh', 'Matematika', 'An-Nahwu'])->assertSee('Khusus Pondok / TMI')->assertSee('X TKJ 1');
    $this->get(route('portal.jadwal', ['jalur' => 'formal']))->assertOk()->assertSee('Matematika')->assertDontSee('An-Nahwu');
    $this->get(route('portal.jadwal', ['jalur' => 'pondok']))->assertOk()->assertSee('An-Nahwu')->assertDontSee('Matematika');
    $this->get(route('portal.profil'))->assertOk()->assertSee('4 TMI A')->assertSee('X TKJ 1');
});
