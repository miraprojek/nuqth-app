<?php

use App\Agent\Actor;
use App\Filament\Pages\Pembinaan\DasborPotensi;
use App\Filament\Pages\Pembinaan\HasilPotensi;
use App\Filament\Pages\Pembinaan\InstrumenPotensi;
use App\Filament\Pages\Pembinaan\KelompokPotensi;
use App\Filament\Pages\Pembinaan\SesiPotensi;
use App\Models\PotensiButir;
use App\Models\PotensiGrouping;
use App\Models\PotensiHasil;
use App\Models\PotensiInstrumen;
use App\Models\PotensiSesi;
use App\Models\PotensiTeks;
use App\Models\Wali;
use App\Queries\Potensi\ProfilPotensi;
use App\Queries\Potensi\RekapPotensi;
use App\Support\Impor\BerkasKmLama;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->unit = unit();
    $this->kelas = kelasUji($this->unit);
    $this->sesi = sesiKmUji($this->unit, [$this->kelas]);
    $this->bk = pengguna('konselor', [$this->unit]);
    $this->santri = array_map(fn (int $i) => santriUji($this->unit, $this->kelas, ['nama' => "Anak Uji {$i}", 'nis' => (string) (4000 + $i), 'jk' => $i % 2 ? 'L' : 'P']), range(1, 4));
    $this->hasil = array_map(fn ($s, $i) => isiKmUji($this->sesi, $s, ['L' => 10 - $i, 'B' => 4 + $i, 'N' => 2]), $this->santri, range(0, 3));
});

it('merangkum kelas: rata-rata, simpangan baku, dominan, band, dan tiga teratas', function () {
    $r = RekapPotensi::sesi($this->sesi, [$this->kelas->id]);
    $l = collect($r['dimensi'])->firstWhere('kode', 'L');

    // L = 100, 90, 80, 70: rata-rata 85, simpangan baku populasi √125 = 11,2 atau sampel √166,7 = 12,9.
    expect($r['peserta'])->toBe(4)->and($r['selesai'])->toBe(4)->and($l['rata'])->toBe(85.0)->and($l['sb'])->toBeIn([11.2, 12.9])
        ->and($l['dominan'])->toBe(4)->and(array_sum($l['band']))->toBe(4)->and($r['teratas'])->toHaveCount(3)->and($r['teratas'][0]['kode'])->toBe('L')->and($r['teratas'][0]['strategi'])->not->toBe('');

    $b = collect(ProfilPotensi::perbandingan($this->hasil[0]))->firstWhere('kode', 'L');
    expect($b['selisih'])->toBe(15.0)->and($b['persentil'])->toBeGreaterThan(80);

    $q = RekapPotensi::kualitas($this->sesi, [$this->kelas->id]);
    expect($q['n'])->toBe(4)->and($q['dimensi'])->toHaveCount(8)->and($q['dimensi'][0]['butir'])->toHaveCount(10);
});

it('menyepakati dominan bila minimal dua sumber', function () {
    $wali = pengguna('wali_santri');
    Wali::query()->create(['user_id' => $wali->id, 'nama' => 'Ibu Uji', 'hubungan' => 'ibu'])->santri()->attach($this->santri[0]->id, ['hubungan' => 'ibu']);
    $ortu = isiKmUji(sesiKmUji($this->unit, [$this->kelas], instrumen: 'KM_ORTU'), $this->santri[0], ['L' => 9, 'N' => 9], Actor::fromUser($wali));
    $t = ProfilPotensi::triangulasi($this->hasil[0]);

    expect(array_keys($t['sumber']))->toBe(['SANTRI', 'WALI_SANTRI'])->and($t['sepakat'])->toBe(['L'])
        // Dibuka dari hasil wali: kolom santri tetap angka angket santri.
        ->and(ProfilPotensi::triangulasi($ortu))->toEqual($t);
});

it('menjalankan halaman dasbor, sesi, hasil, dan instrumen untuk konselor', function () {
    $this->actingAs($this->bk);
    Livewire::test(DasborPotensi::class)->assertOk()->assertSee('Rata-rata per kecerdasan')->assertSee('4/4')->set('kelas', (string) $this->kelas->id)->assertSee('Logika');

    $h = Livewire::test(SesiPotensi::class)->assertSee('Sesi KM')->call('buka', $this->sesi->id)->assertSee('Anak Uji 1')->assertSee('4 selesai');
    $h->set('tab', 'rekap')->assertSee('Heatmap skor')->assertSee('Strategi mengajar')->set('tab', 'kualitas')->assertSee('KR-20')->assertSee('KM-001')
        ->set('tab', 'monitor')->callAction('reset', ['alasan' => 'Salah orang mengisi'], ['lembar' => $this->hasil[3]->lembar_id])->assertSee('3 selesai')
        ->callAction('kertas', ['santri_id' => $this->santri[3]->id, 'jawaban' => str_repeat('1', 79)])->assertHasActionErrors(['jawaban']);
    $h->unmountAction()->callAction('kertas', ['santri_id' => $this->santri[3]->id, 'jawaban' => implode(' ', str_split(str_repeat('1', 80), 10))])->assertHasNoActionErrors()->assertSee('4 selesai');
    $h->callAction('status')->assertSee('Ditutup');

    Livewire::test(HasilPotensi::class)->assertSee('Anak Uji 2')->set('cari', '4001')->assertDontSee('Anak Uji 2')->call('buka', $this->hasil[0]->id)->assertSee('Narasi')->assertSee('Persentil')->assertSee('Triangulasi')
        ->assertSeeInOrder(['Berdasarkan hasil', 'Saran untuk orang tua', 'Saran untuk guru', 'Setiap anak adalah amanah']);
    Livewire::test(InstrumenPotensi::class)->assertSee('KM_ORTU')->set('teks', 'arketipe')->assertOk();
});

it('membuat sesi lewat formulir dan menyunting salinan instrumen unit', function () {
    $this->actingAs($this->bk);
    Livewire::test(SesiPotensi::class)->callAction('buat', ['unit_id' => $this->unit->id, 'tahun_ajaran_id' => $this->kelas->tahun_ajaran_id, 'semester' => 1, 'instrumen_id' => $this->sesi->instrumen_id, 'nama' => 'KM kedua', 'kelas_ids' => [$this->kelas->id]])
        ->assertHasNoActionErrors()->assertSee('KM kedua');
    expect(PotensiSesi::query()->where('nama', 'KM kedua')->sole()->kelas_ids)->toBe([$this->kelas->id]);

    $h = Livewire::test(InstrumenPotensi::class)->set('instrumenId', $this->sesi->instrumen_id)->assertActionHidden('pengaturan')->callAction('salin', ['unit_id' => $this->unit->id])->assertHasNoActionErrors();
    $salinan = PotensiInstrumen::query()->where('unit_id', $this->unit->id)->sole();
    $butir = PotensiButir::query()->where('instrumen_id', $salinan->id)->firstOrFail();
    $h->callAction('butir', ['teks' => 'Pernyataan versi unit.'], ['id' => $butir->id])->assertHasNoActionErrors();
    expect($butir->fresh()->teks)->toBe('Pernyataan versi unit.');

    $kunci = PotensiTeks::untuk($this->unit->id, 'saran_umum')->keys()->first();
    $h->set('teks', 'saran_umum')->callAction('teks', ['isi' => 'Saran versi unit.'], ['kunci' => $kunci])->assertHasNoActionErrors();
    expect(PotensiTeks::untuk($this->unit->id, 'saran_umum')[$kunci]->isi)->toBe('Saran versi unit.')->and(PotensiTeks::untuk(null, 'saran_umum')[$kunci]->isi)->not->toBe('Saran versi unit.');
});

it('membagi, memindah, menyimpan, dan memuat lagi kelompok', function () {
    $this->actingAs($this->bk);
    $h = Livewire::test(KelompokPotensi::class)->set('sesi', (string) $this->sesi->id)->set('kelas', (string) $this->kelas->id)->set('jumlah', 2)->call('bagi')->assertSee('Keseimbangan');
    $awal = $h->get('kelompok');
    expect($h->call('bagi')->get('kelompok'))->toBe($awal);

    $id = $awal[0]['anggota'][0];
    $h->call('pindah', $id, 1)->call('pindah', 999999, 1)->assertSee('Belum disimpan')->call('simpan')->assertSee('Ringkasan WhatsApp');
    $g = PotensiGrouping::query()->sole();
    expect($g->hasil['kelompok'][1]['anggota'])->toContain($id)->and($g->parameter['disunting'])->toBeTrue();

    Livewire::withQueryParams(['kelompok' => $g->id])->test(KelompokPotensi::class)->assertSet('nama', $g->nama)->assertSet('kelompok', $h->get('kelompok'));
    $this->actingAs(pengguna('konselor', [unit('SMA', 'sma')]));
    Livewire::withQueryParams(['kelompok' => $g->id])->test(KelompokPotensi::class)->assertSet('groupingId', null)->assertSet('kelompok', []);
});

it('membatasi wali kelas ke kelas perwaliannya dan menutup halaman bagi peran lain', function () {
    $kelasLain = kelasUji($this->unit, $this->kelas->tahunAjaran, '7B');
    $sesiLain = sesiKmUji($this->unit, [$kelasLain], ['nama' => 'Sesi 7B']);
    $asing = isiKmUji($sesiLain, santriUji($this->unit, $kelasLain, ['nama' => 'Orang Kelas Lain']), ['L' => 8]);
    $wali = ustadzUji($this->unit);
    $wali->user->assignRole('wali_kelas');
    $this->kelas->update(['wali_kelas_id' => $wali->id]);

    $this->actingAs($wali->user);
    Livewire::test(HasilPotensi::class)->assertSee('Anak Uji 1')->assertDontSee('Orang Kelas Lain')->call('buka', $asing->id)->assertDontSee('Triangulasi');
    Livewire::test(SesiPotensi::class)->assertDontSee('Sesi 7B')->call('buka', $sesiLain->id)->assertDontSee('Orang Kelas Lain');
    expect(PotensiHasil::query()->count())->toBeGreaterThan(0);
    $this->get(InstrumenPotensi::getUrl())->assertForbidden();

    $this->actingAs(pengguna('musyrif', [$this->unit]));
    foreach ([DasborPotensi::class, SesiPotensi::class, KelompokPotensi::class, InstrumenPotensi::class] as $halaman) {
        $this->get($halaman::getUrl())->assertForbidden();
    }
    $this->get(HasilPotensi::getUrl())->assertOk()->assertSee('Tidak ada hasil'); // hanya kamar binaan (12E-2)
});

it('membaca berkas hasil lama berkolom JAWABAN atau KM-001 dan menolak judul lain', function () {
    $tulis = function (string $isi): string {
        $p = tempnam(sys_get_temp_dir(), 'km').'.csv';
        file_put_contents($p, $isi);

        return $p;
    };

    expect(BerkasKmLama::baca($tulis("nis,Jawaban,Tanggal,Kode\n4001,1010,2025-08-01,KM-ABCD-2345\n,,,\n"), 'a.csv'))->toBe([['nis' => '4001', 'jawaban' => '1010', 'tanggal' => '2025-08-01', 'kode' => 'KM-ABCD-2345']])
        ->and(BerkasKmLama::baca($tulis("KM-002,NIS,KM-001\nTidak,4002,Ya\n"), 'b.csv')[0]['jawaban'])->toBe(['Ya', 'Tidak'])
        ->and(fn () => BerkasKmLama::baca($tulis("Nama\nx\n"), 'c.csv'))->toThrow(ValidationException::class)
        ->and(fn () => BerkasKmLama::baca($tulis("NIS\n1\n"), 'd.xls'))->toThrow(ValidationException::class);
});
