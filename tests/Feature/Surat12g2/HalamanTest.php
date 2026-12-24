<?php

use App\Actions\Surat\CatatSuratMasuk;
use App\Actions\Surat\SimpanSuratResmi;
use App\Enums\StatusLayanan;
use App\Filament\Pages\Surat\KopSurat;
use App\Filament\Resources\SuratMasuk\Pages\ManageSuratMasuk;
use App\Filament\Resources\SuratResmi\Pages\ManageSuratResmi;
use App\Filament\Resources\SuratResmi\SuratResmiResource;
use App\Models\SuratKeluar;
use App\Models\SuratMasuk;
use App\Models\SuratProfil;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

it('membuat, mengajukan, mengesahkan, dan menerbitkan SPA lewat halaman Surat Resmi', function (): void {
    $o = suratResmiUji();
    masukSebagai($o['sekretaris']);
    Livewire::test(ManageSuratResmi::class)->assertOk()
        ->callAction(TestAction::make('buat')->table(), ['jenis_surat' => 'sk_pengurus', 'masa_khidmat_id' => $o['masa'], 'tanggal' => '2026-07-06', 'rincian' => ['tanggal_rapat' => '2026-06-30']])->assertHasNoFormErrors();
    $sk = SuratKeluar::query()->sole();

    Livewire::test(ManageSuratResmi::class)
        ->callAction(TestAction::make('ubah')->table($sk), ['butir' => ['tembusan' => "Dewan Pembina\n\nArsip"]])->assertHasNoFormErrors()
        ->assertActionHidden(TestAction::make('sahkan')->table($sk))
        ->callAction(TestAction::make('ajukan')->table($sk));
    expect($sk->fresh()->isi_json['tembusan'])->toBe(['Dewan Pembina', 'Arsip'])->and($sk->fresh()->isi_json['tanggal_rapat'])->toBe('2026-06-30')->and($sk->fresh()->status)->toBe(StatusLayanan::Diajukan);

    masukSebagai($o['mudir']);
    Livewire::test(ManageSuratResmi::class)->assertActionHidden(TestAction::make('buat')->table())->callAction(TestAction::make('sahkan')->table($sk));
    expect($sk->fresh()->nomor)->toBe('001/SK-01/PPTDA/VII/2026');

    masukSebagai($o['sekretaris']);
    Livewire::test(ManageSuratResmi::class)->callAction(TestAction::make('spa')->table($sk->fresh()), ['tanggal' => '2026-07-06'])->assertHasNoFormErrors();
    $spa = SuratKeluar::query()->where('jenis_surat', 'spa')->get();
    expect($spa)->toHaveCount(1);
    Livewire::test(ManageSuratResmi::class)->selectTableRecords($spa->modelKeys())->callAction(TestAction::make('ajukanBanyak')->table()->bulk());
    masukSebagai($o['mudir']);
    Livewire::test(ManageSuratResmi::class)->selectTableRecords($spa->modelKeys())->callAction(TestAction::make('sahkanBanyak')->table()->bulk());
    expect($spa->first()->fresh()->status)->toBe(StatusLayanan::Disahkan);
});

it('membuat Surat Tugas dan Keterangan lewat formulir', function (): void {
    $o = suratResmiUji();
    masukSebagai($o['sekretaris']);
    $h = Livewire::test(ManageSuratResmi::class);
    $h->callAction(TestAction::make('buat')->table(), ['jenis_surat' => 'tugas', 'perihal' => 'Mendampingi lomba', 'tanggal' => '2026-08-03', 'rincian' => ['pegawai_ids' => [$o['salman']->id], 'mulai' => '2026-08-05']])->assertHasNoFormErrors();
    $h->callAction(TestAction::make('buat')->table(), ['jenis_surat' => 'keterangan', 'perihal' => 'Surat Keterangan Aktif', 'pegawai_id' => $o['hudzaifah']->id, 'tanggal' => '2026-08-03', 'rincian' => ['keperluan' => 'Administrasi bank']])->assertHasNoFormErrors();

    expect(SuratKeluar::query()->pluck('perihal')->all())->toBe(['Mendampingi lomba', 'Surat Keterangan Aktif']);
    foreach (SuratKeluar::query()->get() as $s) {
        $this->get(route('filament.admin.surat.resmi', $s->id))->assertOk();
    }
});

it('hanya terbuka untuk petugas dan kepala unit, sebatas unitnya', function (): void {
    $o = suratResmiUji();
    jalankan(SimpanSuratResmi::class, $o['sekretaris'], ['jenis_surat' => 'tugas', 'perihal' => 'Tugas Pondok', 'tanggal' => '2026-08-03', 'rincian' => ['pegawai_ids' => [$o['salman']->id]]]);
    masukSebagai($o['salman']->user);
    expect(SuratResmiResource::canAccess())->toBeFalse()->and(KopSurat::canAccess())->toBeFalse();
    $this->get(SuratResmiResource::getUrl())->assertForbidden();
    $this->get(KopSurat::getUrl())->assertForbidden();

    $o['unit']->forceFill(['kepala_user_id' => $o['salman']->user_id])->save();
    Livewire::test(ManageSuratResmi::class)->assertOk()->assertDontSee('Tugas Pondok');
});

it('mengatur kop dan nomor per penerbit, dan menolak penerbit di luar cakupan', function (): void {
    $o = suratResmiUji();
    masukSebagai(pengguna('admin_unit', [$o['unit']]));
    Livewire::test(KopSurat::class)->assertOk()->assertSet('data.penerbit', (string) $o['unit']->id)
        ->fillForm(['kode_surat_lembaga' => 'unit-x', 'lembaga' => 'Unit X', 'kota' => 'Kota Uji', 'penandatangan_nama' => 'Kepala X', 'penandatangan_jabatan' => 'Kepala'])->assertSee('Unit X')
        ->call('simpan')->assertHasNoFormErrors()
        ->callAction('nomorAwal', ['jenis' => 'tugas', 'tahun' => 2026, 'terakhir' => 15])->assertHasNoFormErrors();
    expect(SuratProfil::query()->withoutGlobalScopes()->where('unit_id', $o['unit']->id)->value('kode_surat_lembaga'))->toBe('UNIT-X');

    Livewire::test(KopSurat::class)->set('data.penerbit', 'pondok')->assertForbidden();
});

it('surat masuk menampilkan riwayat berjenjang', function (): void {
    $o = suratResmiUji();
    masukSebagai($o['mudir']);
    $id = jalankan(CatatSuratMasuk::class, $o['sekretaris'], ['tanggal_terima' => '2026-08-03', 'pengirim' => 'Kantor Uji', 'perihal' => 'Undangan', 'sifat' => 'biasa'])->data['id'];
    $s = SuratMasuk::query()->findOrFail($id);
    Livewire::test(ManageSuratMasuk::class)->callAction(TestAction::make('disposisi')->table($s), ['divisi_id' => $o['divisi']['pendidikan'], 'instruksi' => 'Pelajari'])->assertHasNoFormErrors()
        ->mountAction(TestAction::make('rantai')->table($s->fresh()))->assertMountedActionModalSee(['Ust. Hudzaifah', 'Pelajari']);
});
