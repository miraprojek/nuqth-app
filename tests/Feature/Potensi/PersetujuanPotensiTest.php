<?php

use App\Actions\Potensi\Hasil\InputManualAngketKertas;
use App\Actions\Potensi\Persetujuan\CabutPersetujuanPotensi;
use App\Actions\Potensi\Persetujuan\SimpanPersetujuanPotensi;
use App\Actions\Potensi\Portal\MulaiLembarPotensi;
use App\Actions\Potensi\Portal\SimpanAutosavePotensi;
use App\Agent\Actor;
use App\Enums\StatusDokumenVerifikasi;
use App\Models\AsramaGedung;
use App\Models\DokumenVerifikasi;
use App\Models\Kamar;
use App\Models\KamarPenghuni;
use App\Models\PotensiPersetujuan;
use App\Support\Potensi\AksesPotensi;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    Storage::fake('local');
    $this->unit = unit();
    $this->kelas = kelasUji($this->unit);
    $this->santri = santriAkun($this->unit, $this->kelas);
    $this->eq = sesiKmUji($this->unit, [$this->kelas], instrumen: 'EQ');
    $this->konselor = Actor::fromUser(pengguna('konselor', [$this->unit]));
});

it('menolak EQ, SQ, dan penalaran tanpa persetujuan, sedangkan KM tetap boleh', function () {
    $santri = Actor::fromUser($this->santri->user);

    foreach ([$this->eq, sesiKmUji($this->unit, [$this->kelas], instrumen: 'SQ'), sesiKmUji($this->unit, [$this->kelas], instrumen: 'PENALARAN')] as $s) {
        expect(fn () => jalankan(MulaiLembarPotensi::class, $santri, ['sesi_id' => $s->id, 'santri_id' => $this->santri->id]))->toThrow(ValidationException::class, 'persetujuan');
    }

    expect(fn () => jalankan(InputManualAngketKertas::class, $this->konselor, ['sesi_id' => $this->eq->id, 'santri_id' => $this->santri->id, 'jawaban' => ['EQ-001' => 3]]))->toThrow(ValidationException::class, 'persetujuan');
    jalankan(MulaiLembarPotensi::class, $santri, ['sesi_id' => sesiKmUji($this->unit, [$this->kelas])->id, 'santri_id' => $this->santri->id]);

    // Persetujuan EQ saja tidak membuka SQ.
    setujuiUji($this->santri, ['EQ']);
    jalankan(MulaiLembarPotensi::class, $santri, ['sesi_id' => $this->eq->id, 'santri_id' => $this->santri->id]);
    expect(PotensiPersetujuan::query()->withoutGlobalScopes()->sole()->cakupan)->toBe(['EQ']);
});

it('menyembunyikan hasil saat izin dicabut di tengah jalan dan memunculkannya lagi saat disetujui ulang', function () {
    setujuiUji($this->santri, ['EQ', 'SQ']);
    $h = isiLembarUji($this->eq, $this->santri, jawabLikertUji($this->eq, ['EM' => 4]));
    $kode = $h->verifikasi?->kode;
    expect($kode)->toStartWith('EQ.')->and(AksesPotensi::bolehHasil($this->konselor, $h->id))->toBeTrue();

    $sq = sesiKmUji($this->unit, [$this->kelas], instrumen: 'SQ');
    $lembar = jalankan(MulaiLembarPotensi::class, Actor::system(), ['sesi_id' => $sq->id, 'santri_id' => $this->santri->id])->data['lembar_id'];

    jalankan(CabutPersetujuanPotensi::class, $this->konselor, ['santri_id' => $this->santri->id, 'cakupan' => ['EQ', 'SQ'], 'alasan' => 'Permintaan wali lewat telepon']);
    expect(AksesPotensi::bolehHasil($this->konselor, $h->id))->toBeFalse()->and($h->fresh())->not->toBeNull()
        ->and(DokumenVerifikasi::query()->withoutGlobalScopes()->where('kode', $kode)->sole()->status)->toBe(StatusDokumenVerifikasi::Dicabut)
        ->and(fn () => jalankan(SimpanAutosavePotensi::class, Actor::system(), ['lembar_id' => $lembar, 'jawaban' => ['SQ-001' => 3]]))->toThrow(ValidationException::class, 'persetujuan')
        ->and(DB::table('audit_logs')->where('action', 'like', '%cabut%')->count())->toBe(1);

    setujuiUji($this->santri, ['EQ']);
    $baru = $h->fresh()->verifikasi;
    expect(AksesPotensi::bolehHasil($this->konselor, $h->id))->toBeTrue()->and($baru->kode)->not->toBe($kode)->and($baru->status)->toBe(StatusDokumenVerifikasi::Sah);
});

it('mencabut sebagian cakupan tanpa menghapus sisanya', function () {
    setujuiUji($this->santri, ['EQ', 'SQ', 'IQ']);
    jalankan(CabutPersetujuanPotensi::class, $this->konselor, ['santri_id' => $this->santri->id, 'cakupan' => ['IQ'], 'alasan' => 'Wali keberatan atas data IQ']);
    expect(PotensiPersetujuan::query()->withoutGlobalScopes()->whereNull('dicabut_at')->sole()->cakupan)->toEqualCanonicalizing(['EQ', 'SQ']);
});

it('menerima persetujuan mandiri wali untuk anaknya saja, dan mewajibkan scan untuk formulir kertas', function () {
    $wali = waliUji($this->santri);
    $aplikasi = ['cakupan' => ['EQ'], 'cara' => 'APLIKASI'];
    jalankan(SimpanPersetujuanPotensi::class, $wali, [...$aplikasi, 'santri_id' => $this->santri->id]);
    expect(PotensiPersetujuan::query()->withoutGlobalScopes()->sole()->wali_user_id)->toBe($wali->userId);

    $lain = santriAkun($this->unit, $this->kelas);
    $tolak = fn (Actor $a, array $input) => expect(fn () => jalankan(SimpanPersetujuanPotensi::class, $a, $input))->toThrow(AuthorizationException::class);
    $tolak($wali, [...$aplikasi, 'santri_id' => $lain->id]);
    $tolak(Actor::fromUser($this->santri->user), [...$aplikasi, 'santri_id' => $this->santri->id]);
    $tolak($this->konselor, [...$aplikasi, 'santri_id' => $lain->id]); // staf tidak bisa mengaku sebagai wali
    $tolak(Actor::fromUser(pengguna('konselor', [unit('SMA', 'sma')])), ['santri_id' => $lain->id, 'cakupan' => ['EQ'], 'cara' => 'FORMULIR_KERTAS', 'bukti_path' => 'x']);

    expect(fn () => jalankan(SimpanPersetujuanPotensi::class, $this->konselor, ['santri_id' => $lain->id, 'cakupan' => ['EQ'], 'cara' => 'FORMULIR_KERTAS']))->toThrow(ValidationException::class);
    expect(fn () => jalankan(CabutPersetujuanPotensi::class, waliUji($lain), ['santri_id' => $this->santri->id, 'cakupan' => ['EQ'], 'alasan' => 'Bukan anak saya']))->toThrow(AuthorizationException::class);
});

it('membuka hasil KM dan EQ kepada musyrif kamar binaan saja, tanpa penalaran', function () {
    $musyrif = ustadzUji($this->unit);
    $musyrif->user->assignRole('musyrif');
    $asrama = AsramaGedung::query()->create(['unit_id' => $this->unit->id, 'nama' => 'Asrama Uji', 'jk' => 'L']);
    $kamar = Kamar::query()->create(['asrama_gedung_id' => $asrama->id, 'nama' => 'Kamar 1', 'kapasitas' => 10, 'musyrif_id' => $musyrif->id]);
    KamarPenghuni::query()->create(['kamar_id' => $kamar->id, 'santri_id' => $this->santri->id, 'mulai' => today()]);
    $lain = santriAkun($this->unit, $this->kelas);
    setujuiUji($this->santri);
    setujuiUji($lain);
    $eq = isiLembarUji($this->eq, $this->santri, jawabLikertUji($this->eq, []));
    $eqLain = isiLembarUji($this->eq, $lain, jawabLikertUji($this->eq, []));
    $pnl = isiLembarUji($s = sesiKmUji($this->unit, [$this->kelas], instrumen: 'PENALARAN'), $this->santri, ['PNL-001' => 'a']);
    $a = Actor::fromUser($musyrif->user);

    expect(AksesPotensi::hasil($a)->pluck('id')->all())->toBe([$eq->id])->and(AksesPotensi::bolehHasil($a, $eqLain->id))->toBeFalse()
        ->and(AksesPotensi::bolehHasil($a, $pnl->id))->toBeFalse()->and(AksesPotensi::bolehIq($a, $this->unit->id))->toBeFalse()
        ->and(AksesPotensi::bolehHasil($this->konselor, $pnl->id))->toBeTrue();

    jalankan(CabutPersetujuanPotensi::class, $this->konselor, ['santri_id' => $this->santri->id, 'cakupan' => ['EQ'], 'alasan' => 'Permintaan wali lewat telepon']);
    expect(AksesPotensi::hasil($a)->count())->toBe(0);
});
