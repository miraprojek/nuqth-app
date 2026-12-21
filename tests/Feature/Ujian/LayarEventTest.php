<?php

use App\Filament\Resources\UjianEvent\Pages\CreateUjianEvent;
use App\Filament\Resources\UjianEvent\Pages\KelolaUjianEvent;
use App\Filament\Resources\UjianEvent\UjianEventResource;
use App\Filament\Resources\UjianJenis\Pages\ManageUjianJenis;
use App\Models\Ruang;
use App\Models\UjianEvent;
use App\Models\UjianEventPeserta;
use App\Models\UjianJenis;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

it('panitia membuat event, mendaftarkan, mengatur ruang, menempatkan, dan mengubah kelayakan dari layar', function () {
    hariUji();
    $j = duaJalurUji();
    $santri = [santriUji($j['tmi'], $j['biasa']), santriUji($j['smk'], $j['formal'])];
    $ruang = Ruang::query()->create(['kode' => 'R1', 'nama' => 'Aula', 'unit_id' => null]);
    masukSebagai(pengguna('admin_unit', [$j['tmi'], $j['smk']]));

    Livewire::test(CreateUjianEvent::class)
        ->fillForm(['unit_id' => $j['tmi']->id])
        ->assertSchemaStateSet(['tahun_ajaran_id' => $j['biasa']->tahun_ajaran_id])
        ->fillForm(['jenis_ujian' => 'PAS'])
        ->fillForm(['nama' => 'PAS Ganjil', 'moda_utama' => 'campuran', 'semester' => 1, 'tanggal_mulai' => '2026-12-14', 'tanggal_selesai' => '2026-12-20', 'jalur' => 'keduanya'])
        ->fillForm(['kelas_ids' => [$j['biasa']->id, $j['formal']->id]])
        ->call('create')->assertHasNoFormErrors();

    $event = UjianEvent::query()->sole();
    $hal = Livewire::test(KelolaUjianEvent::class, ['record' => $event->id])->assertOk()->assertSee('Belum ada peserta');
    $hal->callAction('daftarkan')->assertHasNoActionErrors();
    $hal->callAction('ruang', ['ruang' => [['ruang_id' => $ruang->id, 'baris' => 2, 'kolom' => 2]]])->assertHasNoActionErrors();
    $hal->callAction('tempatkan', ['ulang' => false])->assertHasNoActionErrors();
    $hal->callAction('maju');

    $p = UjianEventPeserta::query()->where('santri_id', $santri[0]->id)->sole();
    expect($p->ruang_id)->toBe($ruang->id)->and($event->refresh()->status->value)->toBe('persiapan');
    $hal->callAction(TestAction::make('kelayakan')->table($p), ['status_kelayakan' => 'ditangguhkan', 'alasan' => 'Berkas'])->assertHasNoActionErrors();
    expect($p->refresh()->status_kelayakan->value)->toBe('ditangguhkan');
    $hal->assertCanSeeTableRecords(UjianEventPeserta::all())->assertSee('Aula')->assertSee('2/4');
});

it('layar event dibatasi izin dan unit', function () {
    hariUji();
    $j = duaJalurUji();
    $event = UjianEvent::query()->create(['unit_id' => $j['tmi']->id, 'tahun_ajaran_id' => $j['biasa']->tahun_ajaran_id, 'semester' => 1, 'jenis_ujian' => 'PAS', 'nama' => 'X',
        'moda_utama' => 'cbt', 'jalur' => 'pondok_tmi', 'pola_no_peserta' => '{URUT}', 'tanggal_mulai' => '2026-12-14', 'tanggal_selesai' => '2026-12-15', 'status' => 'draft']);

    masukSebagai(pengguna('ustadz', [$j['tmi']]));
    $this->get(UjianEventResource::getUrl('index'))->assertForbidden();
    masukSebagai(pengguna('admin_unit', [$j['smk']]));
    $this->get(UjianEventResource::getUrl('kelola', ['record' => $event]))->assertNotFound();
    masukSebagai(pengguna('mudir'));
    $this->get(UjianEventResource::getUrl('kelola', ['record' => $event]))->assertOk();
    Livewire::test(KelolaUjianEvent::class, ['record' => $event->id])->assertActionHidden('maju')->assertActionHidden('daftarkan')->assertActionHidden('ruang');
});

it('jenis ujian dapat ditambah dan diubah', function () {
    masukSebagai(pengguna('wakil_kurikulum', [unit()]));
    Livewire::test(ManageUjianJenis::class)
        ->callAction('create', ['kode' => 'TRYOUT', 'nama' => 'Try Out', 'moda' => 'cbt', 'setara' => 'kuis', 'urutan' => 20])->assertHasNoActionErrors()
        ->callAction(TestAction::make('edit')->table(UjianJenis::query()->where('kode', 'TRYOUT')->first()), ['nama' => 'Uji Coba', 'perlu_kartu' => false])->assertHasNoActionErrors();
    expect(UjianJenis::query()->where('kode', 'TRYOUT')->sole())->nama->toBe('Uji Coba')->perlu_kartu->toBeFalse();
});
