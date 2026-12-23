<?php

use App\Actions\Potensi\Data\EksporDataPotensiSantri;
use App\Actions\Potensi\Data\HapusDataPotensiSantri;
use App\Actions\Potensi\Persetujuan\CabutPersetujuanPotensi;
use App\Actions\Potensi\Profil\SetujuiProfilPotensi;
use App\Actions\Potensi\Profil\SusunProfilPotensi;
use App\Agent\Actor;
use App\Enums\StatusDokumenVerifikasi;
use App\Enums\StatusProfilPotensi;
use App\Filament\Pages\Pembinaan\ProfilTerpadu;
use App\Models\AuditLog;
use App\Models\DokumenVerifikasi;
use App\Models\PotensiHasil;
use App\Models\PotensiProfil;
use App\Models\PotensiTeks;
use App\Models\User;
use App\Support\Potensi\PersetujuanPotensi;
use App\Support\Settings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    Storage::fake('local');
    $this->unit = unit();
    $this->kelas = kelasUji($this->unit);
    $this->santri = santriAkun($this->unit, $this->kelas, ['nama' => 'Ahmad Fauzi Ramadhan', 'nis' => '2026001']);
    $this->bk = pengguna('konselor', [$this->unit]);
    $this->konselor = Actor::fromUser($this->bk);
    $this->wali = ustadzUji($this->unit);
    $this->wali->user->assignRole('wali_kelas');
    $this->kelas->update(['wali_kelas_id' => $this->wali->id]);
    setujuiUji($this->santri);
});

/** KM (interpersonal dominan), EQ, SQ, dan opsional penalaran untuk santri uji. */
function sumberUji($t, bool $penalaran = false): void
{
    isiKmUji(sesiKmUji($t->unit, [$t->kelas]), $t->santri, ['R' => 10, 'L' => 3]);
    $eq = sesiKmUji($t->unit, [$t->kelas], instrumen: 'EQ');
    isiLembarUji($eq, $t->santri, jawabLikertUji($eq, ['KS' => 4, 'PD' => 1]));
    $sq = sesiKmUji($t->unit, [$t->kelas], instrumen: 'SQ');
    isiLembarUji($sq, $t->santri, jawabLikertUji($sq, ['SB' => 4]));

    if ($penalaran) {
        isiLembarUji(sesiKmUji($t->unit, [$t->kelas], instrumen: 'PENALARAN'), $t->santri, ['PNL-001' => 'a', 'PNL-002' => 'b']);
    }
}

function susunUji($t, bool $setujui = true): PotensiProfil
{
    $id = jalankan(SusunProfilPotensi::class, $t->konselor, ['santri_id' => $t->santri->id, 'tahun_ajaran_id' => $t->kelas->tahun_ajaran_id, 'semester' => 1])->data['profil_id'];

    if ($setujui) {
        jalankan(SetujuiProfilPotensi::class, $t->konselor, ['profil_id' => $id]);
    }

    return PotensiProfil::query()->withoutGlobalScopes()->findOrFail($id);
}

/** HTML yang dipakai membuat PDF terakhir. */
function htmlPdf(Closure $unduh): array
{
    $data = null;
    View::composer('dokumen.potensi.profil', function ($v) use (&$data): void {
        $data ??= $v->getData();
    });
    $r = $unduh();

    return [$r, $data === null ? '' : view('dokumen.potensi.profil', $data)->render()];
}

it('menyusun draf, menolaknya dari cetak dan Portal, lalu mencetak maksimal dua halaman sesudah disetujui BK', function () {
    sumberUji($this);
    iqUji($this->santri, $this->konselor);
    $p = susunUji($this, false);
    $wali = waliUji($this->santri)->userId;
    $wali = User::query()->findOrFail($wali);
    expect($p->status)->toBe(StatusProfilPotensi::Draf)->and($p->iq_eksternal_id)->not->toBeNull()->and((string) json_encode([$p->ringkasan, $p->narasi_terpadu]))->not->toContain('137')->not->toContain('Klasifikasi Rahasia');

    $this->actingAs($this->bk)->get(route('filament.admin.potensi.profil', $p->id))->assertStatus(422);
    $this->actingAs($this->wali->user)->get(route('filament.admin.potensi.profil', $p->id))->assertForbidden();
    $this->actingAs($wali)->get(route('portal.potensi.profil', $p->id))->assertForbidden();
    $this->get(route('portal.potensi'))->assertOk()->assertDontSee('Profil Potensi Terpadu');
    expect(fn () => jalankan(SetujuiProfilPotensi::class, Actor::fromUser(pengguna('mudir', [$this->unit])), ['profil_id' => $p->id]))->toThrow(AuthorizationException::class);

    jalankan(SetujuiProfilPotensi::class, $this->konselor, ['profil_id' => $p->id]);
    $p->refresh();
    expect($p->verifikasi->kode)->toStartWith('PP.')->and($p->verifikasi->periode_label)->toContain($this->unit->kode);

    [$r, $html] = htmlPdf(fn () => $this->actingAs($this->bk)->get(route('filament.admin.potensi.profil', $p->id))->assertOk());
    expect(halamanPdf($r->getContent()))->toBeLessThanOrEqual(2)->and($r->headers->get('Cache-Control'))->toContain('no-store')->and($html)->toContain('137')->toContain('Klasifikasi Rahasia Uji');
    expect(AuditLog::query()->where('action', 'potensi.iq.view')->count())->toBe(1);

    $r = $this->actingAs($wali)->get(route('portal.potensi.profil', $p->id))->assertOk();
    expect(halamanPdf($r->getContent()))->toBeLessThanOrEqual(2);
    $this->get(route('portal.potensi'))->assertOk()->assertSee('Profil Potensi Terpadu')->assertDontSee('Klasifikasi Rahasia Uji')->assertDontSee('Ananda cepat memahami pola');
    $this->actingAs($this->santri->user)->get(route('portal.potensi.profil', $p->id))->assertForbidden();

    // Halaman publik: sah, NIS tersamar, tanpa skor.
    $publik = $this->get(route('verifikasi.dokumen', $p->verifikasi->kode))->assertOk()->assertSee('TERDAFTAR')->getContent();
    expect($publik)->not->toContain('2026001')->not->toContain('Ahmad Fauzi Ramadhan')->not->toContain('Interpersonal')->not->toContain('137')->not->toContain('Klasifikasi Rahasia');
});

it('memberi wali kelas ringkasan tanpa angka IQ dan tanpa penalaran, di layar dan PDF', function () {
    sumberUji($this, true);
    iqUji($this->santri, $this->konselor);
    $p = susunUji($this);

    $html = $this->actingAs($this->wali->user)->get(ProfilTerpadu::getUrl(['profil' => $p->id]))->assertOk()->assertSee('Ananda cepat memahami pola')->assertDontSee('Lihat angka IQ')->assertDontSee('Susun ulang')->assertDontSee('soal benar')->getContent();
    expect($html)->not->toContain('Klasifikasi Rahasia Uji')->not->toContain('Rekomendasi Rahasia Uji');
    [, $pdf] = htmlPdf(fn () => $this->get(route('filament.admin.potensi.profil', $p->id))->assertOk());
    expect($pdf)->toContain('Ananda cepat memahami pola')->not->toContain('Skor IQ')->not->toContain('Klasifikasi Rahasia Uji')->not->toContain('Skor Penalaran');
    expect(AuditLog::query()->where('action', 'potensi.iq.view')->count())->toBe(0)->and(AuditLog::query()->where('action', 'potensi.profil.view')->count())->toBe(2);

    $bk = $this->actingAs($this->bk)->get(ProfilTerpadu::getUrl(['profil' => $p->id]))->assertOk()->assertSee('Lihat angka IQ')->assertSee('Susun ulang')->assertSee('soal benar')->getContent();
    expect($bk)->not->toContain('Klasifikasi Rahasia Uji');
    $this->actingAs(pengguna('wali_kelas', [$this->unit]))->get(ProfilTerpadu::getUrl(['profil' => $p->id]))->assertOk()->assertDontSee('Ahmad Fauzi Ramadhan');
});

it('melabeli penalaran sebagai bukan IQ di PDF saat IQ eksternal tidak ada', function () {
    sumberUji($this, true);
    $p = susunUji($this);
    [, $pdf] = htmlPdf(fn () => $this->actingAs($this->bk)->get(route('filament.admin.potensi.profil', $p->id))->assertOk());
    expect($pdf)->toContain('Skor Penalaran (bukan IQ)')->not->toContain('Skor IQ')->not->toContain('Klasifikasi')
        ->and((string) json_encode($p->narasi_terpadu, JSON_UNESCAPED_UNICODE))->not->toMatch('/\bIQ\b(?! *\))/');
});

it('membuka angka IQ kepada wali hanya saat setelan pondok menyala, dan tetap mencatatnya', function () {
    sumberUji($this);
    iqUji($this->santri, $this->konselor);
    $p = susunUji($this);
    $wali = User::query()->findOrFail(waliUji($this->santri)->userId);
    [, $pdf] = htmlPdf(fn () => $this->actingAs($wali)->get(route('portal.potensi.profil', $p->id))->assertOk());
    expect($pdf)->not->toContain('137')->not->toContain('Ananda cepat memahami pola');

    app(Settings::class)->set('potensi.iq_tampil_wali', true);
    [, $pdf] = htmlPdf(fn () => $this->get(route('portal.potensi.profil', $p->id))->assertOk());
    expect($pdf)->toContain('137')->and(AuditLog::query()->where('action', 'potensi.iq.view')->where('user_id', $wali->id)->count())->toBe(1);
});

it('menjalankan aturan silang dari potensi_teks tanpa deploy', function () {
    sumberUji($this);
    expect(collect(susunUji($this, false)->narasi_terpadu['silang'])->pluck('kunci'))->toContain('PEMIMPIN_KELOMPOK');

    PotensiTeks::query()->withoutGlobalScopes()->where('kunci', 'PEMIMPIN_KELOMPOK')->update(['isi' => 'Kalimat baru dari BK.']);
    PotensiTeks::query()->create(['jenis_analisis' => 'PROFIL', 'kategori' => 'aturan_silang', 'kunci' => 'UJI', 'judul' => 'Aturan uji', 'isi' => 'Aturan tambahan pondok.', 'urut' => 99,
        'data' => ['bidang' => 'pendampingan', 'syarat' => [['sumber' => 'EQ', 'dimensi' => 'PD', 'persen_maks' => 40]]]]);
    $r = susunUji($this, false)->ringkasan['rekomendasi'];
    expect(implode(' ', $r['kegiatan']))->toContain('Kalimat baru dari BK.')->and(implode(' ', $r['pendampingan']))->toContain('Aturan tambahan pondok.');
});

it('mengembalikan profil ke draf dan mencabut QR saat persetujuan dicabut atau profil disusun ulang', function () {
    sumberUji($this);
    $p = susunUji($this);
    $dok = $p->dokumen_verifikasi_id;
    jalankan(CabutPersetujuanPotensi::class, $this->konselor, ['santri_id' => $this->santri->id, 'cakupan' => ['EQ'], 'alasan' => 'Permintaan wali']);
    $p->refresh();
    expect($p->status)->toBe(StatusProfilPotensi::Draf)->and($p->ringkasan)->not->toHaveKey('eq')->and(DokumenVerifikasi::query()->withoutGlobalScopes()->find($dok)->status)->toBe(StatusDokumenVerifikasi::Dicabut);
    expect(fn () => jalankan(SetujuiProfilPotensi::class, $this->konselor, ['profil_id' => $p->id]))->toThrow(ValidationException::class);

    $p = susunUji($this);
    expect($p->ringkasan)->toHaveKeys(['km', 'sq'])->not->toHaveKey('eq');
    $dok = $p->dokumen_verifikasi_id;
    expect(susunUji($this, false)->status)->toBe(StatusProfilPotensi::Draf)->and(DokumenVerifikasi::query()->withoutGlobalScopes()->find($dok)->status)->toBe(StatusDokumenVerifikasi::Dicabut);
});

it('mengekspor data satu santri, dengan IQ hanya untuk pemohon yang berhak', function () {
    sumberUji($this);
    iqUji($this->santri, $this->konselor);
    susunUji($this);
    $buka = function (Actor $a): array {
        $path = jalankan(EksporDataPotensiSantri::class, $a, ['santri_id' => $this->santri->id])->data['path'];
        $zip = new ZipArchive;
        $zip->open($path);
        $nama = array_map(fn (int $i): string => (string) $zip->getNameIndex($i), range(0, $zip->numFiles - 1));
        $json = (string) $zip->getFromName('data-potensi.json');
        $zip->close();
        unlink($path);

        return [implode('|', $nama), $json];
    };
    $audit = fn (): int => AuditLog::query()->where('action', 'potensi.iq.view')->count();

    [$nama, $json] = $buka($this->konselor);
    expect($nama)->toContain('laporan-psikolog')->toContain('laporan-km')->toContain('laporan-eq')->toContain('laporan-sq')->toContain('profil-potensi')
        ->and($json)->toContain('Klasifikasi Rahasia Uji')->not->toContain('kode_dimensi')->not->toContain('"kunci"')->and($audit())->toBe(1);

    // Super Admin memegang semua izin tetapi bukan BK: salinannya tanpa IQ dan tanpa catatan pembukaan IQ.
    [$nama, $json] = $buka(Actor::fromUser(admin()));
    expect($nama)->not->toContain('psikolog')->and($json)->not->toContain('Klasifikasi Rahasia Uji')->not->toContain('137')->and($audit())->toBe(1);
    expect(fn () => $buka(Actor::fromUser($this->wali->user)))->toThrow(AuthorizationException::class);
});

it('menghapus data santri dengan soft delete dan mencabut QR-nya', function () {
    sumberUji($this);
    iqUji($this->santri, $this->konselor);
    $p = susunUji($this);
    expect(fn () => jalankan(HapusDataPotensiSantri::class, $this->konselor, ['santri_id' => $this->santri->id, 'alasan' => 'x']))->toThrow(ValidationException::class);
    jalankan(HapusDataPotensiSantri::class, $this->konselor, ['santri_id' => $this->santri->id, 'alasan' => 'Permintaan tertulis wali']);

    expect(PotensiHasil::query()->withoutGlobalScope('unit')->where('santri_id', $this->santri->id)->count())->toBe(0)
        ->and(PotensiHasil::query()->withoutGlobalScope('unit')->onlyTrashed()->where('santri_id', $this->santri->id)->count())->toBe(3)
        ->and(DokumenVerifikasi::query()->withoutGlobalScopes()->where('subjek_id', $this->santri->id)->where('status', StatusDokumenVerifikasi::Sah->value)->count())->toBe(0);
    $this->actingAs($this->bk)->get(route('filament.admin.potensi.profil', $p->id))->assertForbidden();
});

it('mencetak laporan EQ dan SQ maksimal dua halaman dengan QR sendiri', function () {
    sumberUji($this);

    foreach (['EQ', 'SQ'] as $j) {
        $h = PotensiHasil::query()->withoutGlobalScopes()->where('jenis_analisis', $j)->sole();
        expect($h->verifikasi->kode)->toStartWith("{$j}.");
        $r = $this->actingAs($this->bk)->get(route('filament.admin.potensi.individu', $h->id))->assertOk();
        expect(halamanPdf($r->getContent()))->toBeLessThanOrEqual(2);
        $this->get(route('verifikasi.dokumen', $h->verifikasi->kode))->assertOk()->assertSee('TERDAFTAR')->assertDontSee('2026001');
    }
});

it('menampilkan kartu persetujuan di Portal wali dan memproses izin serta pencabutannya', function () {
    $wali = User::query()->findOrFail(waliUji($this->santri)->userId);
    $this->actingAs($wali)->get(route('portal.potensi'))->assertOk()->assertSee('Persetujuan asesmen')->assertSee('Cabut izin');
    $this->post(route('portal.potensi.cabut'), ['cakupan' => ['IQ'], 'alasan' => 'Ingin bicara dulu'])->assertRedirect();
    expect(PersetujuanPotensi::aktif($this->santri->id, 'IQ'))->toBeFalse();
    $this->post(route('portal.potensi.setujui'), ['cakupan' => ['IQ']])->assertRedirect();
    expect(PersetujuanPotensi::aktif($this->santri->id, 'IQ'))->toBeTrue();
    $this->actingAs($this->santri->user)->get(route('portal.potensi'))->assertOk()->assertDontSee('Persetujuan asesmen');
    $this->post(route('portal.potensi.setujui'), ['cakupan' => ['IQ']])->assertForbidden();
});
