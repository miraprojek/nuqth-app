<?php

use App\Actions\Potensi\Grouping\SimpanGroupingPotensi;
use App\Actions\Potensi\Hasil\HitungUlangHasilPotensi;
use App\Actions\Potensi\Hasil\ImporHasilKmLama;
use App\Actions\Potensi\Hasil\InputManualAngketKertas;
use App\Actions\Potensi\Master\SalinInstrumenUnit;
use App\Actions\Potensi\Master\SimpanInstrumen;
use App\Actions\Potensi\Master\SimpanTeksPotensi;
use App\Actions\Potensi\Portal\MulaiLembarPotensi;
use App\Actions\Potensi\Portal\SelesaikanLembarPotensi;
use App\Actions\Potensi\Portal\SimpanAutosavePotensi;
use App\Actions\Potensi\Sesi\BuatSesiPotensi;
use App\Actions\Potensi\Sesi\ResetLembarPeserta;
use App\Actions\Potensi\Sesi\UbahStatusSesiPotensi;
use App\Agent\Actor;
use App\Enums\StatusDokumenVerifikasi;
use App\Models\DokumenVerifikasi;
use App\Models\KelasSantri;
use App\Models\PotensiButir;
use App\Models\PotensiHasil;
use App\Models\PotensiInstrumen;
use App\Models\PotensiLembar;
use App\Models\PotensiSesi;
use App\Models\Wali;
use App\Support\Potensi\AksesPotensi;
use App\Support\Verifikasi\VerifikasiDokumenService;
use Database\Seeders\PotensiMasterSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->unit = unit();
    $this->kelas = kelasUji($this->unit);
    $this->santri = santriAkun($this->unit, $this->kelas, ['nama' => 'Ahmad Fauzi Ramadhan', 'nis' => '2026001']);
    $this->bk = pengguna('konselor', [$this->unit]);
});

it('membuat sesi, membukanya, lalu menutupnya satu arah', function () {
    $this->seed(PotensiMasterSeeder::class);
    $id = PotensiInstrumen::query()->withoutGlobalScopes()->where('kode', 'KM')->value('id');
    $r = jalankan(BuatSesiPotensi::class, $this->bk, [
        'unit_id' => $this->unit->id, 'tahun_ajaran_id' => $this->kelas->tahun_ajaran_id, 'semester' => 1, 'instrumen_id' => $id, 'nama' => 'KM Kelas 7', 'kelas_ids' => [$this->kelas->id],
    ]);
    $sesi = $r->data['sesi_id'];

    expect($r->data['jumlah_peserta'])->toBe(1)
        ->and(fn () => jalankan(UbahStatusSesiPotensi::class, $this->bk, ['sesi_id' => $sesi, 'status' => 'DITUTUP']))->toThrow(ValidationException::class);

    jalankan(UbahStatusSesiPotensi::class, $this->bk, ['sesi_id' => $sesi, 'status' => 'AKTIF']);
    jalankan(UbahStatusSesiPotensi::class, $this->bk, ['sesi_id' => $sesi, 'status' => 'DITUTUP']);
    expect(PotensiSesi::query()->findOrFail($sesi)->jendela())->toBe('NONAKTIF');
});

it('menghitung santri dua rombel sekali dan memberinya satu lembar', function () {
    $smp = unit('SMP', 'smp');
    $formal = kelasUji($smp, nama: 'VII-A');
    KelasSantri::query()->create(['kelas_id' => $formal->id, 'santri_id' => $this->santri->id, 'tahun_ajaran_id' => $formal->tahun_ajaran_id, 'status' => 'aktif', 'mulai' => '2026-07-13']);
    $lain = santriUji($smp, $formal);
    $sesi = sesiKmUji($this->unit, [$this->kelas, $formal]);

    expect($sesi->peserta()->pluck('id')->sort()->values()->all())->toBe([$this->santri->id, $lain->id]);

    $pemilik = $this->santri->user;
    jalankan(MulaiLembarPotensi::class, $pemilik, ['sesi_id' => $sesi->id, 'santri_id' => $this->santri->id]);
    jalankan(MulaiLembarPotensi::class, $pemilik, ['sesi_id' => $sesi->id, 'santri_id' => $this->santri->id]);
    expect(PotensiLembar::query()->withoutGlobalScopes()->where('santri_id', $this->santri->id)->count())->toBe(1)
        ->and(PotensiLembar::query()->withoutGlobalScopes()->first()->kelas_id)->toBe($this->kelas->id);
});

it('menyimpan otomatis secara idempoten dan menghitung skor di server', function () {
    $sesi = sesiKmUji($this->unit, [$this->kelas]);
    $pemilik = $this->santri->user;
    $lembar = jalankan(MulaiLembarPotensi::class, $pemilik, ['sesi_id' => $sesi->id, 'santri_id' => $this->santri->id])->data['lembar_id'];
    $peta = ['KM-001' => 1, 'KM-002' => 0, 'KM-081' => 1, 'skor' => ['B' => 10], 'KM-003' => ['x']];

    $a = jalankan(SimpanAutosavePotensi::class, $pemilik, ['lembar_id' => $lembar, 'jawaban' => $peta]);
    $audit = DB::table('audit_logs')->count();
    $b = jalankan(SimpanAutosavePotensi::class, $pemilik, ['lembar_id' => $lembar, 'jawaban' => $peta]);
    $l = PotensiLembar::query()->withoutGlobalScopes()->findOrFail($lembar);

    expect($b->data)->toBe($a->data)->toBe(['progres' => 2, 'terjawab' => 2, 'jumlah' => 80])->and($l->jawaban)->toEqual(['KM-001' => 1, 'KM-002' => 0])
        ->and(DB::table('audit_logs')->count())->toBe($audit)
        ->and(fn () => jalankan(SelesaikanLembarPotensi::class, $pemilik, ['lembar_id' => $lembar]))->toThrow(ValidationException::class);

    $kirim = ['lembar_id' => $lembar, 'jawaban' => jawabKm(['L' => 9]), 'skor' => ['B' => 100], 'dominan' => ['B']];
    $hasil = jalankan(SelesaikanLembarPotensi::class, $pemilik, $kirim)->data['hasil_id'];
    $h = PotensiHasil::query()->withoutGlobalScopes()->findOrFail($hasil);

    expect($h->dominan)->toBe(['L'])->and($h->skor['B'])->toBe(0)->and($h->label_profil)->toBe('Unggul Logika')
        ->and(jalankan(SelesaikanLembarPotensi::class, $pemilik, $kirim)->data['hasil_id'])->toBe($hasil)
        ->and(fn () => jalankan(SimpanAutosavePotensi::class, $pemilik, ['lembar_id' => $lembar, 'jawaban' => []]))->toThrow(ValidationException::class);
});

it('menolak pengisi yang bukan pemilik, bukan wali, atau bukan pengajar kelasnya', function () {
    $sesi = sesiKmUji($this->unit, [$this->kelas]);
    $ortu = sesiKmUji($this->unit, [$this->kelas], instrumen: 'KM_ORTU');
    $guru = sesiKmUji($this->unit, [$this->kelas], instrumen: 'KM_GURU');
    $input = fn (PotensiSesi $s) => ['sesi_id' => $s->id, 'santri_id' => $this->santri->id];
    $lain = santriAkun($this->unit, $this->kelas);
    $wali = pengguna('wali_santri');
    $waliLain = pengguna('wali_santri');
    $w = Wali::query()->create(['user_id' => $wali->id, 'nama' => 'Bapak Uji', 'hubungan' => 'ayah']);
    $w->santri()->attach($this->santri->id, ['hubungan' => 'ayah']);
    $pengajar = ustadzUji($this->unit);
    mapelKelasUji($this->kelas, $pengajar);

    expect(fn () => jalankan(MulaiLembarPotensi::class, $lain->user, $input($sesi)))->toThrow(AuthorizationException::class)
        ->and(fn () => jalankan(MulaiLembarPotensi::class, $waliLain, $input($ortu)))->toThrow(AuthorizationException::class)
        ->and(fn () => jalankan(MulaiLembarPotensi::class, $this->santri->user, $input($ortu)))->toThrow(AuthorizationException::class)
        ->and(fn () => jalankan(MulaiLembarPotensi::class, ustadzUji($this->unit)->user, $input($guru)))->toThrow(AuthorizationException::class);

    $h = isiKmUji($ortu, $this->santri, ['L' => 8], Actor::fromUser($wali));
    expect($h->narasi)->toBe([])->and($h->dokumen_verifikasi_id)->toBeNull();
    isiKmUji($guru, $this->santri, ['L' => 8], Actor::fromUser($pengajar->user));
});

it('menerbitkan QR KM tanpa data pribadi dan mencabutnya saat lembar direset', function () {
    $sesi = sesiKmUji($this->unit, [$this->kelas]);
    $h = isiKmUji($sesi, $this->santri, ['L' => 8, 'N' => 9]);
    $kode = $h->verifikasi->kode;

    expect($kode)->toStartWith('KM.2026-1.')->and($h->verifikasi->metadata_publik_json)->toMatchArray(['pemilik' => 'Ahmad F. R.', 'nis' => '2•••', 'kelas' => '7A']);

    $this->get(route('verifikasi.dokumen', $kode))->assertOk()->assertSee('Ahmad F. R.')->assertSee('2•••')->assertDontSee('2026001')->assertDontSee('Fauzi')
        ->assertDontSee('Logika')->assertDontSee('Naturalis');

    jalankan(ResetLembarPeserta::class, $this->bk, ['lembar_id' => $h->lembar_id, 'alasan' => 'Diisi teman sebangku']);
    expect($h->verifikasi->fresh()->status)->toBe(StatusDokumenVerifikasi::Dicabut)->and(PotensiHasil::query()->withoutGlobalScopes()->find($h->id)->deleted_at)->not->toBeNull();

    $baru = isiKmUji($sesi, $this->santri, ['B' => 8]);
    expect($baru->lembar_id)->not->toBe($h->lembar_id)->and($baru->verifikasi->kode)->not->toBe($kode);
});

it('menolak metadata NIS yang belum disamarkan', function () {
    expect(fn () => app(VerifikasiDokumenService::class)->saringMetadata(['nis' => '2026001']))->toThrow(InvalidArgumentException::class)
        ->and(VerifikasiDokumenService::samarkanNis('2026001'))->toBe('2•••');
});

it('mengimpor data KM lama persis seperti sampel paritas dan mempertahankan kode lama', function () {
    $sampel = dataKm()['uji_paritas']['sampel'];
    $sesi = sesiKmUji($this->unit, [$this->kelas]);
    $baris = [];

    foreach ($sampel as $i => $s) {
        santriUji($this->unit, $this->kelas, ['nis' => (string) $s['nis'], 'nama' => "Santri Lama {$i}"]);
        $baris[] = ['nis' => (string) $s['nis'], 'jawaban' => $s['jawaban'], 'tanggal' => '2026-08-01', 'kode' => sprintf('KM-AB12-%04d', $i)];
    }

    $input = ['sesi_id' => $sesi->id, 'baris' => [...$baris, ['nis' => 'ASING', 'jawaban' => '1']], 'pertahankan_kode' => true];
    jalankan(ImporHasilKmLama::class, $this->bk, $input, dryRun: true);
    expect(PotensiHasil::query()->count())->toBe(0);

    $r = jalankan(ImporHasilKmLama::class, $this->bk, $input);
    expect($r->data['disimpan'])->toBe(24)->and($r->data['laporan'][24]['status'])->toBe('galat');

    foreach ($sampel as $s) {
        $h = PotensiHasil::query()->whereRelation('santri', 'nis', $s['nis'])->firstOrFail();
        expect(implode(' ', $h->dominan))->toBe($s['dominan'])->and(array_map(fn ($k) => $h->skor[$k], ['B', 'L', 'G', 'K', 'M', 'R', 'I', 'N']))->toBe($s['skor'])->and($h->flag_kualitas)->not->toContain('TIDAK_LENGKAP');
    }

    $this->get(route('verifikasi.dokumen', 'KM-AB12-0003'))->assertOk();
    $this->get(route('verifikasi.dokumen', 'KM-ZZZZ-9999'))->assertNotFound();
    DokumenVerifikasi::query()->where('kode', 'KM-AB12-0003')->update(['payload_hash' => str_repeat('a', 64)]);
    $this->get(route('verifikasi.dokumen', 'KM-AB12-0003'))->assertNotFound();

    expect(jalankan(ImporHasilKmLama::class, $this->bk, $input)->data['disimpan'])->toBe(0);
});

it('menghitung ulang sesudah instrumen berubah dan menandai QR lama diganti', function () {
    $sesi = sesiKmUji($this->unit, [$this->kelas]);
    $h = isiKmUji($sesi, $this->santri, ['L' => 8, 'N' => 7]);
    $lama = $h->verifikasi;
    expect(jalankan(HitungUlangHasilPotensi::class, $this->bk, ['sesi_id' => $sesi->id])->data)->toBe(['dihitung' => 1, 'berubah' => 0])
        ->and($h->fresh()->dokumen_verifikasi_id)->toBe($lama->id);

    $sesi->instrumen->update(['ambang_dominan' => 75]);
    expect(jalankan(HitungUlangHasilPotensi::class, $this->bk, ['sesi_id' => $sesi->id])->data['berubah'])->toBe(1);
    expect($h->fresh()->dominan)->toBe(['L'])->and($lama->fresh()->status)->toBe(StatusDokumenVerifikasi::Diganti);
});

it('menyimpan angket kertas dan menolak menimpa lembar yang selesai', function () {
    $sesi = sesiKmUji($this->unit, [$this->kelas]);
    $input = ['sesi_id' => $sesi->id, 'santri_id' => $this->santri->id, 'jawaban' => jawabKm(['M' => 8])];
    $r = jalankan(InputManualAngketKertas::class, $this->bk, $input);

    expect(PotensiHasil::query()->findOrFail($r->data['hasil_id'])->dominan)->toBe(['M'])
        ->and(fn () => jalankan(InputManualAngketKertas::class, $this->bk, $input))->toThrow(ValidationException::class);
});

it('menjaga isolasi unit dan kelas perwalian', function () {
    $sesi = sesiKmUji($this->unit, [$this->kelas]);
    $kelasB = kelasUji($this->unit, $this->kelas->tahunAjaran, '7B');
    $wali = ustadzUji($this->unit);
    $wali->user->syncRoles(['wali_kelas']);
    $kelasB->update(['wali_kelas_id' => $wali->id]);
    mapelKelasUji($this->kelas, $wali); // mengajar 7A tidak membuka hasil 7A
    $h = isiKmUji($sesi, $this->santri, ['L' => 8]);
    $luar = pengguna('konselor', [unit('SMP', 'smp')]);
    $boleh = fn ($u) => AksesPotensi::bolehHasil(Actor::fromUser($u->fresh()), $h->id);

    expect($boleh($this->bk))->toBeTrue()->and($boleh($luar))->toBeFalse()->and($boleh($wali->user))->toBeFalse()->and($boleh($this->santri->user))->toBeFalse()
        ->and(fn () => jalankan(ResetLembarPeserta::class, $luar, ['lembar_id' => $h->lembar_id, 'alasan' => 'coba lintas unit']))->toThrow(AuthorizationException::class)
        ->and(fn () => jalankan(HitungUlangHasilPotensi::class, $wali->user, ['sesi_id' => $sesi->id]))->toThrow(AuthorizationException::class);

    $this->kelas->update(['wali_kelas_id' => $wali->id]);
    expect($boleh($wali->user))->toBeTrue();
});

it('menyunting instrumen lewat salinan unit tanpa mengubah bawaan', function () {
    $this->seed(PotensiMasterSeeder::class);
    $global = PotensiInstrumen::query()->withoutGlobalScopes()->where('kode', 'KM')->firstOrFail();
    expect(fn () => jalankan(SimpanInstrumen::class, $this->bk, ['instrumen_id' => $global->id, 'nama' => 'X']))->toThrow(AuthorizationException::class);

    $id = jalankan(SalinInstrumenUnit::class, $this->bk, ['instrumen_id' => $global->id, 'unit_id' => $this->unit->id])->data['instrumen_id'];
    $butir = PotensiButir::query()->where('instrumen_id', $id)->where('kode_butir', 'KM-001')->firstOrFail();
    jalankan(SimpanInstrumen::class, $this->bk, ['instrumen_id' => $id, 'nama' => 'KM Pondok', 'butir' => [['id' => $butir->id, 'teks' => 'Teks pondok']]]);

    expect($butir->fresh()->teks)->toBe('Teks pondok')->and($global->fresh()->nama)->not->toBe('KM Pondok')
        ->and(PotensiInstrumen::untukUnit($this->unit->id)->firstWhere('kode', 'KM')->id)->toBe($id)
        ->and(PotensiInstrumen::query()->withoutGlobalScopes()->findOrFail($id)->butirPakai())->toHaveCount(80)
        ->and(fn () => jalankan(SimpanTeksPotensi::class, $this->bk, ['unit_id' => $this->unit->id, 'kategori' => 'template_narasi', 'kunci' => 'NARASI_PENUTUP', 'isi' => 'Halo {rahasia}']))->toThrow(ValidationException::class);

    jalankan(SimpanTeksPotensi::class, $this->bk, ['unit_id' => $this->unit->id, 'kategori' => 'template_narasi', 'kunci' => 'NARASI_PENUTUP', 'isi' => 'Semangat, {panggilan}!']);
    $h = isiKmUji(sesiKmUji($this->unit, [$this->kelas]), $this->santri, ['L' => 8]);
    expect($h->narasi['paragraf']['penutup'])->toBe('Semangat, Ahmad!');
});

it('menyimpan kelompok otomatis dan memeriksa suntingan', function () {
    $sesi = sesiKmUji($this->unit, [$this->kelas]);
    $semua = [$this->santri, ...array_map(fn () => santriUji($this->unit, $this->kelas), range(1, 7))];

    foreach ($semua as $i => $s) {
        isiKmUji($sesi, $s, [['B', 'L', 'G', 'K'][$i % 4] => 8, 'N' => $i]);
    }

    $dasar = ['sesi_id' => $sesi->id, 'kelas_id' => $this->kelas->id, 'nama' => 'Proyek 1', 'metode' => 'HETEROGEN', 'jumlah' => 2, 'seed' => 7];
    $a = jalankan(SimpanGroupingPotensi::class, $this->bk, $dasar)->data;
    expect(jalankan(SimpanGroupingPotensi::class, $this->bk, $dasar)->data['hasil'])->toBe($a['hasil'])->and(count($a['hasil']['kelompok']))->toBe(2);

    $k = $a['hasil']['kelompok'];
    $k[1]['anggota'][] = array_pop($k[0]['anggota']);
    $b = jalankan(SimpanGroupingPotensi::class, $this->bk, [...$dasar, 'grouping_id' => $a['grouping_id'], 'kelompok' => $k])->data;
    expect($b['grouping_id'])->toBe($a['grouping_id'])->and(count($b['hasil']['kelompok'][1]['anggota']))->toBe(5);

    array_pop($k[1]['anggota']);
    expect(fn () => jalankan(SimpanGroupingPotensi::class, $this->bk, [...$dasar, 'kelompok' => $k]))->toThrow(ValidationException::class);
});
