<?php

use App\Actions\Surat\BuatSpaMassal;
use App\Actions\Surat\CabutSurat;
use App\Actions\Surat\CetakSuratMassal;
use App\Actions\Surat\GantiSurat;
use App\Actions\Surat\SimpanSuratResmi;
use App\Enums\StatusCetak;
use App\Enums\StatusLayanan;
use App\Models\PenugasanPengurus;
use App\Models\SuratCetak;
use App\Models\SuratKeluar;
use App\Support\Surat\DokumenSurat;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

it('memuat rangkap jabatan dan posisi kosong di Lampiran SK serta mencatat nomornya di penugasan', function (): void {
    $o = suratResmiUji();
    $sk = skUji($o);
    $baris = collect($sk->data['isi']['lampiran']);

    expect($sk->nomor)->toBe('001/SK-01/PPTDA/VII/2026')->and($baris)->toHaveCount(4)
        ->and($baris->firstWhere('jabatan', 'Direktur TMI')['keterangan'])->toBe('Merangkap Staf TMI')
        ->and($baris->where('kosong', true)->first())->toMatchArray(['nama' => 'Belum ditetapkan', 'keterangan' => 'Menunggu SK susulan'])
        ->and($sk->data['isi']['hitung'])->toBe(['kosong' => 1, 'posisi' => 4, 'terisi' => 3])
        ->and($sk->data['isi']['memperhatikan'][0])->toContain('30 Juni 2026 M / 15 Muharram 1448 H')
        ->and(PenugasanPengurus::query()->where('nomor_sk', $sk->nomor)->count())->toBe(3)
        ->and(halamanPdf(app(DokumenSurat::class)->pdf($sk)))->toBeLessThanOrEqual(3);
});

it('mewajibkan SK susulan atau pengganti untuk masa khidmat yang sudah ber-SK', function (): void {
    $o = suratResmiUji();
    $sk = skUji($o);
    expect(fn () => skUji($o))->toThrow(ValidationException::class, 'sudah punya SK yang sah');

    tugaskanUji($o, 'staf', $o['salman']);
    $susulan = skUji($o, ['susulan' => true, 'tanggal' => '2026-08-03']);
    expect($susulan->induk_id)->toBe($sk->id)->and($susulan->data['isi']['lampiran'])->toHaveCount(1)
        ->and($susulan->data['isi']['lampiran'][0]['nama'])->toBe('Ust. Salman')
        ->and(jalankan(CabutSurat::class, $o['mudir'], ['surat_keluar_id' => $sk->id, 'alasan' => 'Mencoba cabut induk'])->isOk())->toBeFalse();
});

it('membuat satu SPA per orang dengan rangkap digabung, melewati penandatangan, dan menolak duplikat', function (): void {
    $o = suratResmiUji();
    $o['hudzaifah']->update(['asal_daerah' => 'Kuningan']);
    $sk = skUji($o);
    $h = jalankan(BuatSpaMassal::class, $o['sekretaris'], ['surat_keluar_id' => $sk->id]);
    expect($h->data['ids'])->toHaveCount(1)
        ->and(jalankan(BuatSpaMassal::class, $o['sekretaris'], ['surat_keluar_id' => $sk->id])->isOk())->toBeFalse()
        ->and(jalankan(SimpanSuratResmi::class, $o['sekretaris'], ['surat_keluar_id' => $h->data['ids'][0], 'tanggal' => '2026-07-06', 'rincian' => ['saksi' => [['nama' => 'Saksi Satu', 'jabatan' => 'Sekretaris']]]])->isOk())->toBeTrue();

    $spa = sahkanUji($o, $h->data['ids'][0]);
    $isi = $spa->data['isi'];

    expect($spa->pegawai_id)->toBe($o['hudzaifah']->id)->and($spa->nomor)->toBe('001/SPA-01/PPTDA/VII/2026')
        ->and($isi['penerima'])->toMatchArray(['amanah' => 'Direktur TMI (merangkap Staf TMI)', 'divisi' => 'Pendidikan', 'asal' => 'Kuningan'])
        ->and($isi['sk']['nomor'])->toBe($sk->nomor)->and($isi['pasal'])->toHaveCount(7)
        ->and($isi['pasal'][2]['isi'])->toContain('20 Juli 2026 M / 5 Safar 1448 H')
        ->and($isi['saksi'][0]['nama'])->toBe('Saksi Satu')
        ->and(jalankan(BuatSpaMassal::class, $o['sekretaris'], ['surat_keluar_id' => $sk->id])->isOk())->toBeFalse()
        ->and(halamanPdf(app(DokumenSurat::class)->pdf($spa)))->toBe(2);
});

it('hanya membuka SPA sah untuk pemiliknya', function (): void {
    $o = suratResmiUji();
    $sk = skUji($o);
    $id = jalankan(BuatSpaMassal::class, $o['sekretaris'], ['surat_keluar_id' => $sk->id])->data['ids'][0];
    $pemilik = $o['hudzaifah']->user;
    $this->actingAs($pemilik)->get(route('filament.admin.surat.resmi', $id))->assertForbidden();
    sahkanUji($o, $id);
    $this->get(route('filament.admin.surat.resmi', $id))->assertOk();
    $this->get(route('filament.admin.surat.resmi', $sk->id))->assertForbidden();
    $this->actingAs($o['salman']->user)->get(route('filament.admin.surat.resmi', $id))->assertForbidden();
});

it('mencabut SPA bersama SK-nya dan menggantinya lewat SK pengganti', function (): void {
    $o = suratResmiUji();
    $sk = skUji($o);
    $spa = sahkanUji($o, jalankan(BuatSpaMassal::class, $o['sekretaris'], ['surat_keluar_id' => $sk->id])->data['ids'][0]);
    $sk2 = sahkanUji($o, (int) jalankan(GantiSurat::class, $o['sekretaris'], ['surat_keluar_id' => $sk->id, 'alasan' => 'Perbaikan redaksi SK'])->data['id']);
    $spa2 = SuratKeluar::query()->findOrFail(jalankan(BuatSpaMassal::class, $o['sekretaris'], ['surat_keluar_id' => $sk2->id])->data['ids'][0]);
    expect($spa2->menggantikan_id)->toBe($spa->id)->and($spa->fresh()->status)->toBe(StatusLayanan::Disahkan);
    sahkanUji($o, $spa2->id);
    expect($spa->fresh()->status)->toBe(StatusLayanan::Diganti);

    $h = jalankan(CabutSurat::class, $o['mudir'], ['surat_keluar_id' => $sk2->id, 'alasan' => 'Kepengurusan dibubarkan']);
    expect($h->data['spa_dicabut'])->toBe(1)->and($spa2->fresh()->status)->toBe(StatusLayanan::Dicabut)->and($spa2->fresh()->kunci_spa)->toBeNull()
        ->and(PenugasanPengurus::query()->whereNotNull('nomor_sk')->count())->toBe(0);
});

it('menggabungkan surat sah dalam satu PDF dan menutup unduhannya bila ada yang dicabut', function (): void {
    $o = suratResmiUji();
    $sk = skUji($o);
    $spa = sahkanUji($o, jalankan(BuatSpaMassal::class, $o['sekretaris'], ['surat_keluar_id' => $sk->id])->data['ids'][0]);
    $c = SuratCetak::query()->findOrFail(jalankan(CetakSuratMassal::class, $o['sekretaris'], ['surat_ids' => [$sk->id, $spa->id]])->data['cetak_id']);
    expect($c->status)->toBe(StatusCetak::Selesai)->and($c->jumlah)->toBe(2)
        ->and(fn () => jalankan(CetakSuratMassal::class, pengguna('admin_unit', [$o['unit']]), ['surat_ids' => [$sk->id]]))->toThrow(AuthorizationException::class);

    $this->actingAs($o['sekretaris'])->get(route('filament.admin.surat.cetak', $c->id))->assertOk();
    jalankan(CabutSurat::class, $o['mudir'], ['surat_keluar_id' => $spa->id, 'alasan' => 'Pengurus mengundurkan diri']);
    $this->actingAs($o['sekretaris'])->get(route('filament.admin.surat.cetak', $c->id))->assertForbidden();
});
