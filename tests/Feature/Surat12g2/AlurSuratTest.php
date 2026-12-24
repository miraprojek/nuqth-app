<?php

use App\Actions\Surat\AjukanSurat;
use App\Actions\Surat\BatalkanSuratKeluar;
use App\Actions\Surat\BuatSuratKeluar;
use App\Actions\Surat\CabutSurat;
use App\Actions\Surat\GantiSurat;
use App\Actions\Surat\KembalikanSurat;
use App\Actions\Surat\SahkanSurat;
use App\Actions\Surat\SimpanProfilSurat;
use App\Actions\Surat\SimpanSuratResmi;
use App\Actions\Surat\TerbitkanSuratKeluar;
use App\Actions\Verifikasi\CabutVerifikasiDokumen;
use App\Enums\StatusDokumenVerifikasi;
use App\Enums\StatusLayanan;
use App\Models\SuratKeluar;
use App\Models\User;
use App\Queries\Surat\DataSurat;
use App\Support\Surat\DokumenSurat;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** @param  array<string, mixed>  $o */
function tugasUji(array $o, array $isi = [], ?User $oleh = null): int
{
    return (int) jalankan(SimpanSuratResmi::class, $oleh ?? $o['sekretaris'], ['jenis_surat' => 'tugas', 'tanggal' => '2026-08-03', 'perihal' => 'Mendampingi lomba pramuka',
        'rincian' => ['pegawai_ids' => [$o['hudzaifah']->id, $o['salman']->id], 'tempat' => 'Bumi Perkemahan', 'mulai' => '2026-08-10', 'selesai' => '2026-08-12'], ...$isi])->data['id'];
}

it('mengesahkan oleh orang lain, memberi nomor, dan membekukan kop serta logo', function (): void {
    $o = suratResmiUji();
    $kop = ['kode_surat_lembaga' => 'PPTDA', 'lembaga' => 'Pondok Uji', 'kota' => 'Kota Uji'];
    Storage::disk('local')->put('surat-logo/a.png', logoUji('A'));
    jalankan(SimpanProfilSurat::class, $o['sekretaris'], [...$kop, 'logo_path' => 'surat-logo/a.png']);
    $s = sahkanUji($o, tugasUji($o));

    expect($s->nomor)->toBe('001/ST-01/PPTDA/VIII/2026')->and($s->status)->toBe(StatusLayanan::Disahkan)
        ->and($s->data['isi']['pegawai'][0])->toMatchArray(['nama' => 'Ust. Hudzaifah', 'jabatan' => 'Direktur TMI'])
        ->and($s->verifikasi->status)->toBe(StatusDokumenVerifikasi::Sah);

    Storage::disk('local')->put('surat-logo/b.png', logoUji('B'));
    jalankan(SimpanProfilSurat::class, $o['sekretaris'], [...$kop, 'kode_surat_lembaga' => 'BARU', 'lembaga' => 'Nama Baru', 'logo_path' => 'surat-logo/b.png']);
    $baru = sahkanUji($o, tugasUji($o));
    $s->refresh();

    expect($baru->nomor)->toBe('002/ST-01/BARU/VIII/2026')->and($baru->data['kop']['lembaga'])->toBe('Nama Baru')
        ->and($s->data['kop'])->toMatchArray(['lembaga' => 'Pondok Uji', 'kode' => 'PPTDA', 'logo' => 'surat-logo/'.hash('sha256', logoUji('A')).'.png'])
        ->and(Storage::disk('local')->get($s->data['kop']['logo']))->toBe(logoUji('A'))
        ->and($baru->data['kop']['logo'])->not->toBe($s->data['kop']['logo']);
});

it('menolak pengesahan oleh pembuat atau pengaju', function (): void {
    $o = suratResmiUji();
    $o['sekretaris']->givePermissionTo('surat_resmi.sahkan');
    $id = tugasUji($o);
    jalankan(AjukanSurat::class, $o['sekretaris'], ['surat_keluar_id' => $id]);
    $h = jalankan(SahkanSurat::class, $o['sekretaris'], ['surat_keluar_id' => $id]);

    expect($h->isOk())->toBeFalse()->and($h->message)->toContain('tidak boleh mengesahkannya sendiri')
        ->and(SuratKeluar::query()->find($id)->nomor)->toBeNull();
});

it('menolak pengesahan bila isi atau kop berubah sejak diajukan', function (): void {
    $o = suratResmiUji();
    $id = tugasUji($o);
    jalankan(AjukanSurat::class, $o['sekretaris'], ['surat_keluar_id' => $id]);
    jalankan(SimpanProfilSurat::class, $o['sekretaris'], ['kode_surat_lembaga' => 'PPTDA', 'lembaga' => 'Diubah Diam-diam', 'kota' => 'Kota Uji']);

    expect(fn () => jalankan(SahkanSurat::class, $o['mudir'], ['surat_keluar_id' => $id]))->toThrow(ValidationException::class, 'berubah sejak surat diajukan');
    jalankan(KembalikanSurat::class, $o['mudir'], ['surat_keluar_id' => $id, 'catatan' => 'Periksa kopnya']);
    expect(sahkanUji($o, $id)->nomor)->toBe('001/ST-01/PPTDA/VIII/2026'); // nomor tidak berlubang
});

it('membatasi surat ke unit penerbit dan memberi kepala unit hak mengesahkan surat unitnya saja', function (): void {
    $o = suratResmiUji();
    $lain = unit('SMK', 'smk');
    $admin = pengguna('admin_unit', [$o['unit']]);
    $kepala = pengguna('ustadz', [$o['unit']]);
    $o['unit']->forceFill(['kepala_user_id' => $kepala->id])->save();
    $isi = ['unit_id' => $o['unit']->id, 'penandatangan_nama' => 'Kepala Uji'];
    jalankan(SimpanProfilSurat::class, $admin, ['unit_id' => $o['unit']->id, 'kode_surat_lembaga' => 'UNITKU', 'lembaga' => 'Unit Uji', 'kota' => 'Kota Uji']);
    $id = tugasUji($o, $isi, $admin);
    $pondok = tugasUji($o);
    jalankan(AjukanSurat::class, $o['sekretaris'], ['surat_keluar_id' => $pondok]);

    expect(fn () => tugasUji($o, ['unit_id' => $lain->id], $admin))->toThrow(AuthorizationException::class)
        ->and(fn () => tugasUji($o, [], $admin))->toThrow(AuthorizationException::class)
        ->and(fn () => jalankan(SahkanSurat::class, $kepala, ['surat_keluar_id' => $pondok]))->toThrow(AuthorizationException::class)
        ->and(fn () => jalankan(SahkanSurat::class, $admin, ['surat_keluar_id' => $pondok]))->toThrow(AuthorizationException::class);

    $s = sahkanUji($o, $id, $admin, $kepala);
    expect($s->nomor)->toBe('001/ST-01/UNITKU/VIII/2026')->and($s->data['kop']['lembaga'])->toBe('Unit Uji');

    $this->actingAs($admin)->get(route('filament.admin.surat.resmi', $s->id))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    $this->get(route('filament.admin.surat.resmi', $pondok))->assertForbidden();
    $this->actingAs(pengguna('admin_unit', [$lain]))->get(route('filament.admin.surat.resmi', $s->id))->assertForbidden();
    $this->actingAs(pengguna('ustadz', [$o['unit']]))->get(route('filament.admin.surat.resmi', $s->id))->assertForbidden();
});

it('mengubah status QR saat surat dicabut atau diganti, tanpa data pribadi di halaman publik', function (): void {
    $o = suratResmiUji();
    $s = sahkanUji($o, tugasUji($o));
    $url = $s->verifikasi->url();
    $this->get($url)->assertOk()->assertSee('001/ST-01/PPTDA/VIII/2026')->assertSee('Penugasan pegawai')->assertDontSee('Hudzaifah')->assertDontSee('pramuka')->assertDontSee('Ust. Pimpinan');

    expect(fn () => jalankan(CabutSurat::class, $o['sekretaris'], ['surat_keluar_id' => $s->id, 'alasan' => 'Salah menulis tujuan']))->toThrow(AuthorizationException::class)
        ->and(fn () => jalankan(CabutVerifikasiDokumen::class, $o['mudir'], ['dokumen_verifikasi_id' => $s->dokumen_verifikasi_id, 'alasan' => 'Lewat pintu lain']))->toThrow(ValidationException::class);

    $ganti = (int) jalankan(GantiSurat::class, $o['sekretaris'], ['surat_keluar_id' => $s->id, 'alasan' => 'Tanggal tugas berubah'])->data['id'];
    expect(jalankan(GantiSurat::class, $o['sekretaris'], ['surat_keluar_id' => $s->id, 'alasan' => 'Tanggal tugas berubah'])->isOk())->toBeFalse()
        ->and($s->fresh()->status)->toBe(StatusLayanan::Disahkan);
    $baru = sahkanUji($o, $ganti);
    expect($s->fresh()->status)->toBe(StatusLayanan::Diganti)->and($s->verifikasi->fresh()->status)->toBe(StatusDokumenVerifikasi::Diganti)
        ->and($s->verifikasi->fresh()->diganti_oleh_id)->toBe($baru->dokumen_verifikasi_id);

    jalankan(CabutSurat::class, $o['mudir'], ['surat_keluar_id' => $baru->id, 'alasan' => 'Kegiatan dibatalkan panitia']);
    expect($baru->fresh()->status)->toBe(StatusLayanan::Dicabut)->and($baru->verifikasi->fresh()->status)->toBe(StatusDokumenVerifikasi::Dicabut);
    $this->get($baru->verifikasi->url())->assertOk()->assertSee('dicabut', false);
});

it('menolak penanda yang belum terisi dan NIK sebagai nomor penandatangan', function (): void {
    $o = suratResmiUji();
    $id = tugasUji($o, ['isi' => 'Tugas untuk {nama_yang_salah}.']);

    expect(fn () => jalankan(AjukanSurat::class, $o['sekretaris'], ['surat_keluar_id' => $id]))->toThrow(ValidationException::class, '{nama_yang_salah}')
        ->and(fn () => tugasUji($o, ['penandatangan_nama' => 'A', 'penandatangan_nomor' => '3201010101010001']))->toThrow(ValidationException::class);
});

it('menerangkan pegawai dan santri, serta menolak santri unit lain', function (): void {
    $o = suratResmiUji();
    $admin = pengguna('admin_unit', [$o['unit']]);
    $buat = fn (array $isi) => jalankan(SimpanSuratResmi::class, $admin, ['jenis_surat' => 'keterangan', 'unit_id' => $o['unit']->id, 'tanggal' => '2026-08-03', 'penandatangan_nama' => 'Kepala Uji', ...$isi]);
    $santri = santriUji($o['unit']);
    $id = $buat(['santri_id' => $santri->id, 'isi' => '{nama_santri} aktif di {lembaga}.', 'rincian' => ['keperluan' => 'Beasiswa']])->data['id'];
    $s = SuratKeluar::query()->findOrFail($id);
    $html = app(DokumenSurat::class);

    expect(app(DataSurat::class)->susun($s)['isi'])->toMatchArray(['keperluan' => 'Beasiswa'])
        ->and(app(DataSurat::class)->susun($s)['isi']['uraian'])->toContain($santri->nama)
        ->and(halamanPdf($html->pdf($s)))->toBe(1)
        ->and(fn () => $buat(['santri_id' => santriUji(unit('SMK', 'smk'))->id]))->toThrow(ValidationException::class)
        ->and(halamanPdf($html->pdf(SuratKeluar::query()->findOrFail(tugasUji($o)))))->toBe(1);
});

it('menolak surat resmi di alur surat umum', function (): void {
    $o = suratResmiUji();
    $s = sahkanUji($o, tugasUji($o));
    $o['sekretaris']->givePermissionTo('surat.keluar');

    foreach ([[TerbitkanSuratKeluar::class, []], [BatalkanSuratKeluar::class, ['alasan' => 'Coba lewat umum']], [BuatSuratKeluar::class, ['kode' => 'X', 'tanggal' => '2026-08-03', 'tujuan' => 'X', 'perihal' => 'X', 'isi' => 'X']]] as [$aksi, $isi]) {
        expect(fn () => jalankan($aksi, $o['sekretaris'], ['surat_keluar_id' => $s->id, ...$isi]))->toThrow(ValidationException::class);
    }

    $this->actingAs($o['sekretaris'])->get(route('filament.admin.layanan.surat-keluar', $s->id))->assertNotFound();
});
