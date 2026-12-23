<?php

use App\Agent\Actor;
use App\Livewire\Potensi\DaftarAngketGuru;
use App\Livewire\Potensi\IsiAngket;
use App\Models\PotensiHasil;
use App\Models\PotensiLembar;
use App\Models\Wali;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    $this->unit = unit();
    $this->kelas = kelasUji($this->unit);
    $this->santri = santriAkun($this->unit, $this->kelas, ['nama' => 'Ahmad Fauzi Ramadhan', 'nis' => '2026001']);
    $this->sesi = sesiKmUji($this->unit, [$this->kelas]);
});

/** Tidak ada kunci rahasia, kode dimensi per butir, atau nama dimensi di HTML maupun snapshot. */
function tanpaBocor(string $isi): void
{
    $isi = html_entity_decode($isi);
    expect($isi)->not->toContain('kode_dimensi')->not->toContain('kunci')->not->toContain('Naturalis')->not->toContain('"skor"');
    // Butir hanya berisi id + teks.
    expect(preg_match('/\\\\u0022id\\\\u0022:\\\\u0022KM-\d{3}\\\\u0022,\\\\u0022(?!teks)/', $isi))->toBe(0);
}

it('menampilkan angket di portal dan mengisinya tanpa membocorkan dimensi atau kunci', function () {
    $this->actingAs($this->santri->user);
    $this->get(route('portal.potensi'))->assertOk()->assertSee('Sesi KM')->assertSee('Mulai');
    tanpaBocor($this->get(route('portal.potensi.isi', $this->sesi->id))->assertOk()->assertSee('80')->getContent());

    $uji = Livewire::test(IsiAngket::class, ['sesi' => $this->sesi->id])->call('mulai')->assertSee('KM-001')->assertSee('Terkadang tanpa sadar');
    tanpaBocor($uji->html().json_encode($uji->snapshot));

    $uji->call('simpan', ['KM-001' => 1, 'KM-002' => 0])->assertReturned(['ok' => true, 'pesan' => null, 'progres' => 2]);
    tanpaBocor($this->get(route('portal.potensi.isi', $this->sesi->id))->getContent());
    $this->get(route('portal.potensi'))->assertSee('Lanjutkan 2%');

    // Belum lengkap: ditahan sampai pengisi menegaskan.
    $uji->call('selesai', ['KM-001' => 1])->assertNoRedirect();
    $uji->call('selesai', jawabKm(['L' => 8, 'B' => 9]))->assertRedirect(route('portal.potensi'));
    expect(PotensiHasil::query()->withoutGlobalScopes()->sole()->dominan)->toBe(['B', 'L']);

    $this->get(route('portal.potensi'))->assertSee('Selesai')->assertSee('Berbahasa')->assertSee('Unduh PDF Laporan');
});

it('memblokir halaman angket yang bukan miliknya', function () {
    $lain = santriAkun($this->unit, kelasUji($this->unit, nama: '7B'));
    $this->actingAs($lain->user)->get(route('portal.potensi.isi', $this->sesi->id))->assertForbidden();
    $this->get(route('portal.potensi'))->assertOk()->assertSee('Belum ada angket');
});

it('menolak perubahan properti santri dari peramban', function () {
    $this->actingAs($this->santri->user)->get(route('portal.potensi'))->assertOk();
    $uji = Livewire::test(IsiAngket::class, ['sesi' => $this->sesi->id])->assertOk();
    expect(fn () => $uji->set('santriId', 999))->toThrow(CannotUpdateLockedPropertyException::class);
});

it('memberi PDF laporan hanya kepada pemilik saat hasil dibuka', function () {
    $h = isiKmUji($this->sesi, $this->santri, ['L' => 8, 'N' => 9]);
    $url = route('portal.potensi.pdf', $h->id);
    $wali = pengguna('wali_santri');
    Wali::query()->create(['user_id' => $wali->id, 'nama' => 'Bapak Uji', 'hubungan' => 'ayah'])->santri()->attach($this->santri->id, ['hubungan' => 'ayah']);

    foreach ([$this->santri->user, $wali] as $pemilik) {
        $r = $this->actingAs($pemilik)->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        expect($r->headers->get('Cache-Control'))->toContain('no-store')->toContain('private')->and($r->getContent())->toStartWith('%PDF');
    }

    expect(DB::table('audit_logs')->where('subject_type', 'like', '%otensi%asil%')->where('subject_id', $h->id)->count())->toBeGreaterThanOrEqual(2);

    $this->actingAs(santriAkun($this->unit, $this->kelas)->user)->get($url)->assertForbidden();
    $this->actingAs(pengguna('wali_santri'))->get($url)->assertForbidden();

    $this->sesi->update(['tampil_hasil' => false]);
    $this->actingAs($this->santri->user)->get($url)->assertForbidden();
    $this->get(route('portal.potensi'))->assertDontSee('Unduh PDF Laporan')->assertDontSee('Naturalis');
});

it('memberi guru hanya angket santri di kelasnya', function () {
    $guru = sesiKmUji($this->unit, [$this->kelas], instrumen: 'KM_GURU');
    $pengajar = ustadzUji($this->unit);
    mapelKelasUji($this->kelas, $pengajar);

    $this->actingAs($pengajar->user);
    Livewire::test(DaftarAngketGuru::class)->assertSee('Ahmad Fauzi Ramadhan')->assertSee('0/1 selesai');
    Livewire::test(IsiAngket::class, ['sesi' => $guru->id, 'santri' => $this->santri->id])->call('mulai')->call('selesai', jawabUntuk($guru, ['L' => 8]))->assertRedirect(route('angket-guru'));
    expect(PotensiLembar::query()->withoutGlobalScopes()->sole()->penilai_user_id)->toBe($pengajar->user_id);

    $this->actingAs(ustadzUji($this->unit)->user)->get(route('angket-guru.isi', [$guru->id, $this->santri->id]))->assertForbidden();
    // Hasil angket pengamat tidak pernah tampil di Portal.
    $this->actingAs($this->santri->user)->get(route('portal.potensi'))->assertDontSee('Unduh PDF');
    expect(Actor::fromUser($pengajar->user)->can('potensi.hasil_kelas'))->toBeFalse();
});
