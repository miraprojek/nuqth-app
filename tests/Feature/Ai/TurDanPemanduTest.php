<?php

use App\Actions\Ai\TanyaPemandu;
use App\Actions\Akun\CatatProgresTur;
use App\Agent\Risk;
use App\Integrations\Ai\PenyediaPalsu;
use App\Models\TurProgres;
use App\Models\User;
use App\Models\Wali;
use App\Support\Pemandu\PetaFitur;
use App\Support\Settings;
use App\Support\Tur\RegistriTur;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

/*
| Tur Panduan Interaktif (D-129) & AI Agent Pemandu (D-130): skenario per peran, progres R1 diri sendiri,
| Pemandu R0 yang tidak pernah membocorkan / menautkan halaman di luar izin, cadangan lokal, dan permintaan operasional.
*/

/** @return array{0: User, 1: User} akun santri & wali yang terhubung ke satu santri */
function santriDanWaliPortal(): array
{
    $unit = unit();
    $kelas = kelasUji($unit, null, '7B-Pemandu');
    $akunWali = pengguna('wali_santri', [], ['email' => 'wali.pemandu@contoh.test', 'phone' => '6281234509999']);
    $wali = Wali::query()->create(['nama' => 'Bapak Pemandu', 'hubungan' => 'ayah', 'user_id' => $akunWali->id, 'phone' => '6281234509999']);
    $akunSantri = pengguna('santri', [], ['email' => 'santri.pemandu@contoh.test']);
    $s = santriUji($unit, $kelas, ['nama' => 'Santri Pemandu', 'user_id' => $akunSantri->id]);
    $s->wali()->attach($wali->id, ['hubungan' => 'ayah', 'is_utama' => true]);

    return [$akunSantri, $akunWali];
}

beforeEach(fn () => aiPalsu());

it('memfilter skenario tur per peran dan menyisipkan data hanya skenario milik pengguna', function () {
    $ustadz = pengguna('ustadz');
    $bendahara = pengguna('bendahara');
    $wali = pengguna('wali_santri');

    expect(array_keys(RegistriTur::untuk(admin(), 'admin')))->toContain('admin_mudir')
        ->and(array_keys(RegistriTur::untuk($ustadz, 'admin')))->toBe(['ustadz', 'amanah', 'surat_saya'])
        ->and(array_keys(RegistriTur::untuk($bendahara, 'admin')))->toBe(['bendahara', 'amanah', 'surat_saya'])
        ->and(array_keys(RegistriTur::untuk($wali, 'portal')))->toBe(['wali'])
        ->and(RegistriTur::untuk($wali, 'admin'))->toBe([]);

    masukSebagai($ustadz);
    $html = $this->get('/admin')->assertOk()->getContent();

    expect($html)->toContain('id="nq-tur-data"')->toContain('data-nq-panduan')->toContain('Tanya Pemandu AI')->toContain('Mulai Tur Interaktif')
        ->toContain('data-nq-tur="ringkasan-kerja"')->toContain('data-testid="tawaran-tur"')
        ->and($html)->not->toContain('"admin_mudir"')->not->toContain('"bendahara"');
});

it('mencatat progres tur (R1 diri sendiri); tawaran tidak muncul lagi; skenario peran lain ditolak', function () {
    $ustadz = pengguna('ustadz');

    expect(RegistriTur::perluDitawarkan($ustadz, 'admin'))->toBe('ustadz');
    expect(fn () => jalankan(CatatProgresTur::class, $ustadz, ['skenario' => 'bendahara', 'status' => 'selesai', 'langkah' => 3]))
        ->toThrow(ValidationException::class);

    masukSebagai($ustadz);
    $this->postJson('/tur/progres', ['skenario' => 'ustadz', 'status' => 'selesai', 'langkah' => 7, 'versi' => 1])->assertOk()->assertJson(['ok' => true]);

    expect(TurProgres::query()->where('user_id', $ustadz->id)->sole()->only(['skenario', 'status', 'langkah_terakhir']))
        ->toBe(['skenario' => 'ustadz', 'status' => 'selesai', 'langkah_terakhir' => 7])
        ->and(RegistriTur::perluDitawarkan($ustadz, 'admin'))->toBeNull();
    $this->get('/admin')->assertOk()->assertDontSee('data-testid="tawaran-tur"', false);

    expect(fn () => jalankan(CatatProgresTur::class, agentActor(Risk::R1), ['skenario' => 'ustadz', 'status' => 'selesai', 'langkah' => 1]))
        ->toThrow(AuthorizationException::class);
});

it('tombol Nanti menyembunyikan tawaran untuk sesi ini saja tanpa menulis data', function () {
    $bendahara = pengguna('bendahara');
    masukSebagai($bendahara);

    $this->from('/admin')->post('/tur/nanti', ['skenario' => 'bendahara'])->assertRedirect('/admin');
    $this->get('/admin')->assertOk()->assertDontSee('data-testid="tawaran-tur"', false);
    expect(TurProgres::query()->count())->toBe(0);
});

it('Pemandu hanya memberi tombol ke halaman yang boleh dibuka; aksi & URL asing dari model dibuang', function () {
    $ustadz = pengguna('ustadz');
    masukSebagai($ustadz);
    $peta = collect(PetaFitur::untuk($ustadz, 'admin'));
    $urlBoleh = $peta->pluck('url')->all();

    expect($peta->pluck('kunci'))->not->toContain('tagihan')->not->toContain('token_agent');

    PenyediaPalsu::antre('Buka menu tagihan di https://jahat.test/curi [AKSI:buka:tagihan] [AKSI:buka:token_agent] [AKSI:tur:'.$peta->first()['kunci'].']');
    $r = $this->postJson('/admin/pemandu', ['pertanyaan' => 'Di mana melihat tunggakan tagihan?', 'konteks' => Crypt::encryptString('Ringkasan')])
        ->assertOk()->json();

    expect($r['sumber'])->toBe('ai')
        ->and($r['teks'])->not->toContain('https://jahat.test')->not->toContain('[AKSI')
        ->and(collect($r['tombol'])->pluck('url')->diff($urlBoleh)->all())->toBe([])
        ->and(collect($r['tombol'])->pluck('jenis')->all())->toBe(['tur']);

    // Konteks halaman berasal dari token server; token palsu diabaikan.
    $sistem = PenyediaPalsu::panggilan()[0]['sistem'];
    expect($sistem)->toContain('Halaman aktif pengguna: Ringkasan')->not->toContain('Tagihan &');
    $this->postJson('/admin/pemandu', ['pertanyaan' => 'absen kelas', 'konteks' => 'bukan-token'])->assertOk();
    expect(PenyediaPalsu::panggilan()[1]['sistem'])->not->toContain('Halaman aktif');
});

it('Pemandu mencocokkan menu yang relevan dan menawarkan Buka Halaman + Tunjukkan di Layar', function () {
    masukSebagai(admin());

    $r = $this->postJson('/admin/pemandu', ['pertanyaan' => 'Di mana token AI agent dibuat?'])->assertOk()->json();

    expect($r['tombol'])->not->toBeEmpty()
        ->and(collect($r['tombol'])->pluck('jenis')->all())->toContain('buka')->toContain('tur')
        ->and(collect($r['tombol'])->firstWhere('jenis', 'buka')['url'])->toContain('/admin/agent/token');
});

it('cadangan lokal saat Pemandu nonaktif/luring, dan permintaan operasional tidak dieksekusi', function () {
    app(Settings::class)->set('ai.pemandu_aktif', false);
    masukSebagai(admin());

    $r = $this->postJson('/admin/pemandu', ['pertanyaan' => 'Di mana token AI agent?'])->assertOk()->json();
    expect($r['sumber'])->toBe('lokal')->and($r['teks'])->toContain('Mungkin ini yang Anda cari')
        ->and(collect($r['tombol'])->pluck('url')->implode(' '))->toContain('/admin/agent/token')
        ->and(PenyediaPalsu::panggilan())->toBe([]);

    app(Settings::class)->set('ai.pemandu_aktif', true);
    $r = $this->postJson('/admin/pemandu', ['pertanyaan' => 'Tolong hapus data santri Ahmad sekarang'])->assertOk()->json();
    expect($r['risiko'])->toBe('R3')->and($r['teks'])->toContain('R3')->toContain('tidak dapat menjalankannya');

    expect(TanyaPemandu::niat('terbitkan pengumuman libur'))->toBe('R2')
        ->and(TanyaPemandu::niat('catat setoran hafalan'))->toBe('R1')
        ->and(TanyaPemandu::niat('di mana jadwal saya'))->toBeNull();
});

it('Pemandu portal: wali hanya mendapat menu portal wali; santri tidak pernah mendapat tagihan', function () {
    [$santri, $wali] = santriDanWaliPortal();

    masukSebagai($wali);
    $this->get('/portal')->assertOk()->assertSee('data-nq-bantuan', false)->assertSee('id="nq-tur-data"', false);
    $r = $this->postJson('/portal/pemandu', ['pertanyaan' => 'Di mana mengunggah bukti transfer tagihan?'])->assertOk()->json();
    expect(collect($r['tombol'])->pluck('url')->implode(' '))->toContain('/portal/tagihan')->not->toContain('/admin');

    masukSebagai($santri);
    $r = $this->postJson('/portal/pemandu', ['pertanyaan' => 'Di mana tagihan saya?'])->assertOk()->json();
    expect(collect($r['tombol'])->pluck('url')->implode(' '))->not->toContain('/portal/tagihan')->not->toContain('/admin');
});
