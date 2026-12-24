<?php

use App\Actions\Organisasi\SimpanMasaKhidmat;
use App\Filament\Pages\Organisasi\BaganOrganisasi;
use App\Filament\Resources\Divisi\Pages\ManageDivisi;
use App\Filament\Resources\MasaKhidmat\Pages\ManageMasaKhidmat;
use App\Filament\Resources\PenugasanPengurus\Pages\ManagePenugasanPengurus;
use App\Filament\Resources\StrukturOrganisasi\Pages\ManageStrukturOrganisasi;
use App\Models\AuditLog;
use App\Models\PenugasanPengurus;
use App\Models\StrukturOrganisasi;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

it('bagan terbuka untuk staf biasa, tanpa tombol kelola, dan menampilkan tupoksi', function () {
    $o = organisasiUji();
    tugaskanUji($o, 'pimpinan', $o['pegawai'][0]);
    tugaskanUji($o, 'direktur', $o['pegawai'][0]);
    StrukturOrganisasi::query()->findOrFail($o['jabatan']['direktur'])->update(['tupoksi' => ['tugas_pokok' => 'Memimpin TMI sehari-hari.', 'fungsi' => ['Menyusun program']]]);
    masukSebagai(pengguna('ustadz', [$o['unit']]));

    Livewire::test(BaganOrganisasi::class)->assertOk()->assertSee(['Pimpinan Pondok', 'Ust. Salman', 'Utama, merangkap', 'Belum ditetapkan', '2/4'])
        ->assertActionHidden('ekspor')->assertActionHidden('penugasan')
        ->mountAction('tupoksi', ['id' => $o['jabatan']['direktur']])->assertMountedActionModalSee(['Memimpin TMI sehari-hari.', 'Menyusun program', 'Melapor ke Pimpinan']);

    foreach (['divisi', 'masa-khidmat', 'penugasan'] as $h) {
        $this->get("/admin/organisasi/{$h}")->assertForbidden();
    }
    $this->get(route('filament.admin.organisasi.pengurus', ['masa' => $o['masa']]))->assertForbidden();
});

it('bagan unit lain tidak bisa dibuka lewat parameter dan ekspornya 403', function () {
    $o = organisasiUji();
    $smp = unit('SMP', 'smp');
    $masaSmp = jalankan(SimpanMasaKhidmat::class, $o['sekretaris'], ['nama' => 'Rahasia SMP', 'unit_id' => $smp->id, 'mulai_at' => '2026-07-01', 'selesai_at' => '2027-06-30'])->data['id'];
    masukSebagai(pengguna('admin_unit', [$o['unit']]));

    Livewire::withQueryParams(['masa' => $masaSmp])->test(BaganOrganisasi::class)->assertDontSee('Rahasia SMP')->assertSee('2026/2027');
    $this->get(route('filament.admin.organisasi.pengurus', ['masa' => $masaSmp]))->assertForbidden();
    $this->get(route('filament.admin.organisasi.pengurus', ['masa' => $o['masa']]))->assertOk()->assertDownload('pengurus-pondok-20262027.xlsx');
    expect(AuditLog::query()->where('action', 'organisasi.catat_ekspor_pengurus')->count())->toBe(1);
});

it('tugaskan, jadikan utama, ganti, dan cabut lewat tabel', function () {
    $o = organisasiUji();
    [$a, $b] = $o['pegawai'];
    masukSebagai($o['sekretaris']);
    $h = Livewire::test(ManagePenugasanPengurus::class);

    foreach (['pimpinan', 'direktur'] as $j) {
        $h->callAction(TestAction::make('tugaskan')->table(), ['masa_khidmat_id' => $o['masa'], 'struktur_organisasi_id' => $o['jabatan'][$j], 'pegawai_id' => $a->id])->assertHasNoFormErrors();
    }
    [$utama, $rangkap] = PenugasanPengurus::query()->orderBy('id')->get()->all();
    $h->assertCanSeeTableRecords([$utama, $rangkap])
        ->callAction(TestAction::make('utama')->table($rangkap))
        ->callAction(TestAction::make('ganti')->table($utama), ['pegawai_id' => $b->id, 'tanggal' => '2026-08-03', 'alasan' => 'Rotasi tugas'])->assertHasNoFormErrors()
        ->callAction(TestAction::make('cabut')->table($rangkap), ['alasan' => 'Mengundurkan diri'])->assertHasNoFormErrors();

    expect(PenugasanPengurus::query()->orderBy('id')->get()->map(fn (PenugasanPengurus $p): string => $p->status->value)->all())->toBe(['diganti', 'dicabut', 'aktif']);
});

it('form jabatan mengubah baris menjadi butir tupoksi dan bisa mengosongkan atasan', function () {
    $o = organisasiUji();
    masukSebagai($o['sekretaris']);
    $j = StrukturOrganisasi::query()->findOrFail($o['jabatan']['staf']);

    Livewire::test(ManageStrukturOrganisasi::class)
        ->callAction(TestAction::make('ubah')->table($j), ['atasan_id' => null, 'fungsi' => "Mengajar\n\n  Membimbing  ", 'tugas_pokok' => 'Membantu direktur'])->assertHasNoFormErrors();
    expect($j->refresh()->atasan_id)->toBeNull()->and($j->divisi_id)->toBe($o['divisi']['pendidikan'])->and($j->formasi)->toBe(2)
        ->and($j->tupoksi)->toEqual(['tugas_pokok' => 'Membantu direktur', 'fungsi' => ['Mengajar', 'Membimbing']]);

    Livewire::test(ManageDivisi::class)->callAction(TestAction::make('tambah')->table(), ['nama' => 'Dapur', 'urutan' => 8])->assertHasNoFormErrors()->assertSee('Dapur');
    Livewire::test(ManageMasaKhidmat::class)->callAction(TestAction::make('tambah')->table(), ['nama' => '2027/2028', 'mulai_at' => '2027-07-01', 'selesai_at' => '2028-06-30'])->assertHasNoFormErrors()->assertSee('2027/2028');
});

it('admin unit wajib memilih unit dan tidak melihat tombol pada baris pondok', function () {
    $o = organisasiUji();
    masukSebagai(pengguna('admin_unit', [$o['unit']]));

    Livewire::test(ManageDivisi::class)->assertActionHidden(TestAction::make('ubah')->table($o['divisi']['pimpinan']))
        ->callAction(TestAction::make('tambah')->table(), ['nama' => 'Kurikulum', 'urutan' => 1])->assertHasFormErrors(['unit_id' => 'required']);
});
