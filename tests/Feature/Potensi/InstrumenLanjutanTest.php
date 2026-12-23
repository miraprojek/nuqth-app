<?php

use App\Actions\Potensi\Hasil\HitungUlangNormaPenalaran;
use App\Actions\Potensi\Master\SimpanInstrumen;
use App\Actions\Potensi\Master\SimpanTeksPotensi;
use App\Actions\Potensi\Master\ValidasiInstrumenPotensi;
use App\Actions\Potensi\Portal\MulaiLembarPotensi;
use App\Actions\Potensi\Portal\SelesaikanLembarPotensi;
use App\Actions\Potensi\Portal\SimpanAutosavePotensi;
use App\Agent\Actor;
use App\Livewire\Potensi\DaftarAngketGuru;
use App\Livewire\Potensi\IsiAngket;
use App\Models\PotensiButir;
use App\Models\PotensiHasil;
use App\Models\PotensiInstrumen;
use App\Models\PotensiLembar;
use App\Models\PotensiNorma;
use App\Models\PotensiTeks;
use App\Queries\Potensi\ProfilPotensi;
use App\Queries\Potensi\RekapPotensi;
use Database\Seeders\PotensiMasterSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    $this->unit = unit();
    $this->kelas = kelasUji($this->unit);
    $this->santri = santriAkun($this->unit, $this->kelas);
    setujuiUji($this->santri);
    $this->konselor = Actor::fromUser(pengguna('konselor', [$this->unit]));
});

function sesiLanjutan($uji, string $kode)
{
    return sesiKmUji($uji->unit, [$uji->kelas], instrumen: $kode);
}

it('mengisi angket Likert di Portal tanpa membocorkan dimensi, arah, atau kunci', function () {
    $sq = sesiLanjutan($this, 'SQ');
    $this->actingAs($this->santri->user);
    $this->get(route('portal.potensi'))->assertOk()->assertSee('Mulai'); // middleware memasang KonteksPortal
    $uji = Livewire::test(IsiAngket::class, ['sesi' => $sq->id])->call('mulai')->assertSee('Sangat Tidak Sesuai')->assertSee('SQ-001');
    $isi = html_entity_decode($uji->html().json_encode($uji->snapshot));
    expect($isi)->not->toContain('kode_dimensi')->not->toContain('kunci')->not->toContain('NEGATIF')->not->toContain('arah')->not->toContain('Muraqabah');

    $uji->call('simpan', ['SQ-001' => 4, 'SQ-002' => 9, 'EQ-001' => 1])->assertReturned(['ok' => true, 'pesan' => null, 'progres' => 2]);
    $uji->call('selesai', jawabLikertUji($sq, ['SY' => 1, 'IH' => 4]))->assertRedirect(route('portal.potensi'));

    $h = PotensiHasil::query()->withoutGlobalScopes()->sole();
    expect($h->kategori['SY'])->toBe('Perlu Dikembangkan')->and($h->persen['IH'])->toBe(100)->and($h->verifikasi?->kode)->toStartWith('SQ.')
        ->and(implode(' ', $h->narasi['paragraf']))->toContain('Syukur')->not->toContain('Perlu Dikembangkan');
    $this->get(route('portal.potensi'))->assertOk()->assertSee('Sedang Tumbuh')->assertDontSee('Perlu Dikembangkan');
});

it('menegakkan batas waktu tes penalaran di server dan tidak pernah menampilkan IQ', function () {
    $s = sesiLanjutan($this, 'PENALARAN');
    $a = Actor::fromUser($this->santri->user);
    $this->actingAs($this->santri->user);
    $this->get(route('portal.potensi'))->assertOk();
    $uji = Livewire::test(IsiAngket::class, ['sesi' => $s->id])->call('mulai')->assertSee('Sisa waktu');
    expect(html_entity_decode($uji->html().json_encode($uji->snapshot)))->not->toContain('kunci')->not->toContain('kode_dimensi');
    $lembar = PotensiLembar::query()->withoutGlobalScopes()->sole();
    $kunci = PotensiButir::query()->whereIn('instrumen_id', [$s->instrumen_id])->pluck('kunci', 'kode_butir')->all();

    jalankan(SimpanAutosavePotensi::class, $a, ['lembar_id' => $lembar->id, 'jawaban' => ['PNL-001' => $kunci['PNL-001'], 'PNL-002' => 'z']]);
    expect($lembar->fresh()->jawaban)->toBe(['PNL-001' => $kunci['PNL-001']]);

    $this->travel(21)->minutes();
    expect(fn () => jalankan(SimpanAutosavePotensi::class, $a, ['lembar_id' => $lembar->id, 'jawaban' => $kunci]))->toThrow(ValidationException::class, 'berakhir');
    // Kunci lengkap yang dikirim sesudah tenggat diabaikan; yang dihitung hanya jawaban tersimpan.
    jalankan(SelesaikanLembarPotensi::class, $a, ['lembar_id' => $lembar->id, 'jawaban' => $kunci]);
    $h = PotensiHasil::query()->withoutGlobalScopes()->sole();
    expect($h->skor_total)->toBe(1.0)->and($h->persentil)->toBeNull()->and($h->flag_kualitas)->toContain('NORMA_BELUM_ADA')->and($h->dokumen_verifikasi_id)->toBeNull()
        ->and($lembar->fresh()->durasi_detik)->toBe(20 * 60);
    $this->get(route('portal.potensi'))->assertSee('Skor Penalaran (bukan IQ)')->assertSee('Norma belum tersedia');
});

it('membentuk norma lokal mulai 30 santri dan memperbarui persentil lama', function () {
    $s = sesiLanjutan($this, 'PENALARAN');
    $kunci = PotensiButir::query()->where('instrumen_id', $s->instrumen_id)->pluck('kunci', 'kode_butir')->all();
    $isi = fn ($santri, int $benar) => isiLembarUji($s, $santri, array_slice($kunci, 0, $benar, true));
    $pertama = $isi($this->santri, 10);

    foreach (range(1, 28) as $i) {
        $x = santriUji($this->unit, $this->kelas);
        setujuiUji($x, ['PENALARAN']);
        $isi($x, 1 + $i % 9);
    }

    $norma = fn () => jalankan(HitungUlangNormaPenalaran::class, $this->konselor, ['unit_id' => $this->unit->id, 'instrumen_id' => $s->instrumen_id]);
    $norma();
    expect($pertama->fresh()->persentil)->toBeNull()->and($pertama->fresh()->flag_kualitas)->toContain('NORMA_BELUM_ADA');

    $x = santriUji($this->unit, $this->kelas);
    setujuiUji($x, ['PENALARAN']);
    $isi($x, 3);
    $norma();
    expect($pertama->fresh()->persentil)->toBe(98.3)->and($pertama->fresh()->flag_kualitas)->not->toContain('NORMA_BELUM_ADA')
        ->and(PotensiNorma::query()->withoutGlobalScopes()->distinct()->pluck('kelompok')->all())->toBe([$this->unit->kode.'-'.$this->kelas->tingkat])
        ->and(PotensiNorma::query()->withoutGlobalScopes()->count())->toBe(16);
    expect(fn () => jalankan(HitungUlangNormaPenalaran::class, Actor::fromUser(pengguna('admin_unit', [$this->unit])), ['unit_id' => $this->unit->id, 'instrumen_id' => $s->instrumen_id]))->toThrow(AuthorizationException::class);
});

it('menghitung alpha dengan butir negatif dibalik dan membakukan instrumen dengan alasan', function () {
    $s = sesiLanjutan($this, 'EQ');

    foreach (range(1, 12) as $i) {
        $x = santriUji($this->unit, $this->kelas);
        setujuiUji($x, ['EQ']);
        isiLembarUji($s, $x, jawabLikertUji($s, ['KD' => 1 + $i % 4], 1 + $i % 3));
    }

    // Jawaban seragam per dimensi → konsistensi sempurna; tanpa pembalikan alpha akan jatuh.
    $mutu = RekapPotensi::kualitas($s, [$this->kelas->id]);
    expect($mutu['n'])->toBe(12)->and($mutu['dimensi'][0]['kr20'])->toBe(1.0)->and($mutu['dimensi'][0]['tafsir'])->toBe('Sangat baik');

    $eq = $s->instrumen;
    $butir = $eq->butir()->first();
    jalankan(SimpanInstrumen::class, Actor::system(), ['instrumen_id' => $eq->id, 'butir' => [['id' => $butir->id, 'teks' => $butir->teks, 'aktif' => false]]]);
    $eq->update(['aktif' => true]);
    expect(fn () => jalankan(ValidasiInstrumenPotensi::class, Actor::system(), ['instrumen_id' => $eq->id]))->toThrow(ValidationException::class, 'belum memenuhi ambang');

    $id = jalankan(ValidasiInstrumenPotensi::class, Actor::system(), ['instrumen_id' => $eq->id, 'alasan' => 'Sudah ditelaah BK dan dewan asatidz'])->data['instrumen_id'];
    $baku = PotensiInstrumen::query()->withoutGlobalScopes()->findOrFail($id);
    expect($baku->only(['versi', 'status_validasi', 'aktif']))->toBe(['versi' => 2, 'status_validasi' => 'BAKU', 'aktif' => true])->and($baku->butir()->count())->toBe(39)
        ->and($eq->fresh()->aktif)->toBeFalse()->and(PotensiInstrumen::untukUnit($this->unit->id)->firstWhere('kode', 'EQ')->id)->toBe($id)
        ->and(PotensiInstrumen::query()->withoutGlobalScopes()->where('kode', 'EQ_WALI')->sole()->dimensi_ref_id)->toBe($id)
        ->and(PotensiHasil::query()->withoutGlobalScopes()->where('instrumen_id', $eq->id)->count())->toBe(12);
    $b = $baku->butir()->first();
    expect(fn () => jalankan(SimpanInstrumen::class, Actor::system(), ['instrumen_id' => $id, 'butir' => [['id' => $b->id, 'teks' => $b->teks, 'aktif' => false]]]))->toThrow(ValidationException::class, 'uji coba');
});

it('memberi wali kelas angket EQ_WALI dan menggabungkannya dalam triangulasi', function () {
    $wali = ustadzUji($this->unit);
    $this->kelas->update(['wali_kelas_id' => $wali->id]);
    $eqw = sesiLanjutan($this, 'EQ_WALI');
    $tanpa = santriUji($this->unit, $this->kelas, ['nama' => 'Belum Disetujui']);
    $this->actingAs($wali->user);
    Livewire::test(DaftarAngketGuru::class)->assertSee($this->santri->nama)->assertSee('Menunggu persetujuan');
    Livewire::test(IsiAngket::class, ['sesi' => $eqw->id, 'santri' => $this->santri->id])->call('mulai')->call('selesai', jawabLikertUji($eqw, ['EM' => 4]))->assertRedirect(route('angket-guru'));
    expect(fn () => jalankan(MulaiLembarPotensi::class, Actor::fromUser($wali->user), ['sesi_id' => $eqw->id, 'santri_id' => $tanpa->id]))->toThrow(ValidationException::class);

    $diri = isiLembarUji($s = sesiLanjutan($this, 'EQ'), $this->santri, jawabLikertUji($s, ['EM' => 4, 'KD' => 2]));
    $t = ProfilPotensi::triangulasi($diri);
    expect(array_keys($t['sumber']))->toBe(['SANTRI', 'WALI_ASUH'])->and($t['sepakat'])->toBe(['EM'])
        ->and(array_unique(array_column(ProfilPotensi::perbandingan($diri), 'persentil')))->toBe([null]);
});

it('menyunting dan menambah aturan silang, dengan syarat yang harus punya pembatas', function () {
    $dasar = ['unit_id' => null, 'jenis_analisis' => 'PROFIL', 'kategori' => 'aturan_silang', 'judul' => 'Uji', 'isi' => 'Teks uji.', 'bidang' => 'kegiatan'];
    $this->seed(PotensiMasterSeeder::class);
    jalankan(SimpanTeksPotensi::class, Actor::system(), [...$dasar, 'kunci' => 'PONDOK_1', 'syarat' => [['sumber' => 'EQ', 'dimensi' => 'em', 'persen_di_atas' => 70]]]);
    expect(PotensiTeks::untuk(null, 'aturan_silang', 'PROFIL')['PONDOK_1']->data)->toBe(['bidang' => 'kegiatan', 'syarat' => [['sumber' => 'EQ', 'dimensi' => 'EM', 'persen_di_atas' => 70]]]);
    expect(fn () => jalankan(SimpanTeksPotensi::class, Actor::system(), [...$dasar, 'kunci' => 'PONDOK_2', 'syarat' => [['sumber' => 'EQ', 'dimensi' => 'EM']]]))->toThrow(ValidationException::class, 'butuh');
});
