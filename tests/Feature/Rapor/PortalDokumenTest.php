<?php

use App\Enums\Semester;
use App\Filament\Pages\RaporKelas;
use App\Models\DokumenVerifikasi;
use App\Models\Rapor;
use App\Models\Wali;
use App\Queries\Akademik\DataRapor;
use Livewire\Livewire;

/* Tahap 12D-1 (7/8): unduhan dokumen ber-QR di portal (milik sendiri, periode terbit) & tombol dokumen di Rapor Kelas. */

it('portal: wali mengunduh rapor & KHS anaknya yang terbit; rapor anak lain 403, belum terbit 404, ASTS terbit 200', function () {
    $k = khsKelas();
    isiKhs($k, 0, ['harian' => 80, 'pts' => 78, 'pas' => 82]);
    isiKhs($k, 1, ['harian' => 60, 'pts' => 58, 'pas' => 62]);
    [$ahmad, $budi] = $k['santri'];
    $kelas = $k['j']['biasa'];
    $rekap = app(DataRapor::class)->kelas($kelas, Semester::Ganjil);
    $dasar = ['kelas_id' => $kelas->id, 'unit_id' => $kelas->unit_id, 'tahun_ajaran_id' => $kelas->tahun_ajaran_id, 'semester' => 1, 'template' => 'diniyah'];
    $terbit = Rapor::query()->create([...$dasar, 'santri_id' => $ahmad->id, 'status' => 'terbit', 'nomor' => 'R-PORTAL-1', 'data' => app(DataRapor::class)->snapshot($rekap, $ahmad->id)]);
    $draf = Rapor::query()->create([...$dasar, 'santri_id' => $budi->id, 'status' => 'draft', 'asts_diterbitkan_pada' => now()]);

    $wali = pengguna('wali_santri', [], ['email' => 'wali-dok@contoh.test', 'phone' => '6281234509991']);
    $ahmad->wali()->attach(Wali::query()->create(['nama' => 'Bapak Ahmad', 'hubungan' => 'ayah', 'user_id' => $wali->id, 'phone' => '6281234509991'])->id, ['hubungan' => 'ayah', 'is_utama' => true]);
    $akunBudi = pengguna('santri', [], ['email' => 'budi-dok@contoh.test']);
    $budi->forceFill(['user_id' => $akunBudi->id])->save();

    $res = $this->actingAs($wali)->get(route('portal.dokumen', ['rapor', $terbit->id]))->assertOk();
    expect($res->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($res->headers->get('Cache-Control'))->toContain('no-store')->toContain('private')
        ->and($res->getContent())->toStartWith('%PDF');
    $this->get(route('portal.dokumen', ['khs', $terbit->id]))->assertOk();
    $this->get(route('portal.dokumen', ['rapor', $draf->id]))->assertForbidden();
    $this->get(route('portal.nilai'))->assertOk()->assertSee(route('portal.dokumen', ['khs', $terbit->id]), false)->assertDontSee(route('portal.dokumen', ['asts', $terbit->id]), false);

    $this->actingAs($akunBudi)->get(route('portal.dokumen', ['rapor', $draf->id]))->assertNotFound();
    $this->get(route('portal.dokumen', ['profil', $draf->id]))->assertNotFound();
    $this->get(route('portal.dokumen', ['asts', $draf->id]))->assertOk();
    $this->get(route('portal.dokumen', ['rapor', $terbit->id]))->assertForbidden();
    $this->get(route('portal.nilai'))->assertOk()->assertSee(route('portal.dokumen', ['asts', $draf->id]), false);

    expect(DokumenVerifikasi::query()->withoutGlobalScopes()->where('subjek_id', $ahmad->id)->where('kode', 'like', 'KHS.%')->exists())->toBeTrue()
        ->and(DokumenVerifikasi::query()->withoutGlobalScopes()->where('subjek_id', $budi->id)->where('kode', 'like', 'ASTS.%')->exists())->toBeTrue();
});

it('Rapor Kelas: grup Dokumen ber-QR untuk rombel pondok berisi Buku 3 bahasa, ASTS, KHS', function () {
    $k = khsKelas();
    $this->actingAs(admin());

    Livewire::test(RaporKelas::class, ['kelasId' => $k['j']['biasa']->id])
        ->assertOk()->assertSee('Dokumen ber-QR')->assertSee('Buku Rapor Pondok (ID·AR·EN)')->assertSee('KHS berbobot')
        ->assertSee(route('filament.admin.akademik.rapor-dokumen', ['kelas' => $k['j']['biasa']->id, 'semester' => 1, 'bagian' => 'khs']), false);

    Livewire::test(RaporKelas::class, ['kelasId' => $k['j']['formal']->id])
        ->assertOk()->assertSee('Rapor Kurikulum Merdeka')->assertDontSee('KHS berbobot');
});
