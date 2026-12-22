<?php

use App\Actions\Lisan\AturUjianLisan;
use App\Actions\Lisan\BukaMajelis;
use App\Actions\Lisan\FinalkanMajelis;
use App\Actions\Lisan\ImporRekapLisan;
use App\Actions\Lisan\KoreksiNilaiLisan;
use App\Actions\Lisan\PutarTokenLayar;
use App\Actions\Lisan\SimpanNilaiLisan;
use App\Actions\Lisan\SimpanPenguji;
use App\Actions\Lisan\SimpanPosLisan;
use App\Actions\Lisan\SusunKelompok;
use App\Actions\Lisan\SusunPengujiOtomatis;
use App\Actions\Lisan\SusunRotasi;
use App\Actions\Lisan\UbahGiliran;
use App\Agent\Actor;
use App\Enums\KehadiranUjian;
use App\Enums\StatusGiliran;
use App\Filament\Resources\UjianEvent\Pages\PelaksanaanLisanEvent;
use App\Livewire\TugasUjian\ModePenguji;
use App\Models\Santri;
use App\Models\UjianLisanGiliran;
use App\Models\UjianLisanMajelis;
use App\Models\UjianLisanPos;
use App\Models\User;
use App\Queries\Ujian\TugasSaya;
use App\Queries\Ujian\UjianSantri;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/* Tahap 12C-2 (8/11): Mode Penguji, antrean, finalisasi, koreksi, impor rekap, layar ruang tunggu, portal. */

afterEach(fn () => Carbon::setTestNow());

/** Event lisan berlangsung hari ini: pos A-01 (putra) dan A-02 (putri), satu putaran, penguji terisi + santri senior. */
function lisanJalanUji(): array
{
    $s = lisanUji();
    $e = $s['event']->id;
    $sys = Actor::system();
    jalankan(AturUjianLisan::class, $sys, ['ujian_event_id' => $e, 'hari' => ['2026-12-14'], 'jeda_menit' => 2, 'slot' => [['mulai' => '07:30', 'selesai' => '11:00']]]);
    foreach (['L', 'P'] as $jk) {
        jalankan(SimpanPosLisan::class, $sys, ['ujian_event_id' => $e, 'mapel_id' => $s['mapel']['QRN']->id, 'jk' => $jk,
            'maks_penguji' => 2, 'menit' => 10, 'per_giliran' => 1, 'ujian_lisan_template_id' => $s['tpl']]);
    }
    jalankan(SusunKelompok::class, $sys, ['ujian_event_id' => $e, 'ukuran' => 5]);
    jalankan(SusunRotasi::class, $sys, ['ujian_event_id' => $e]);
    jalankan(SusunPengujiOtomatis::class, $sys, ['ujian_event_id' => $e]);

    $posA = UjianLisanPos::query()->where('kode', 'A-01')->firstOrFail();
    $senior = santriUji($s['j']['tmi'], null, ['jk' => 'L', 'nama' => 'Senior Penguji']);
    $akunSenior = pengguna('santri', [$s['j']['tmi']], ['name' => 'Senior Penguji']);
    $senior->forceFill(['user_id' => $akunSenior->id])->save();
    jalankan(SimpanPenguji::class, $sys, ['ujian_event_id' => $e, 'ujian_lisan_pos_id' => $posA->id, 'tanggal' => '2026-12-14', 'peran' => 'anggota', 'santri_id' => $senior->id]);
    $s['event']->forceFill(['status' => 'berlangsung'])->save();

    $majelis = UjianLisanMajelis::query()->where('ujian_lisan_pos_id', $posA->id)->firstOrFail();
    $ketua = User::query()->where('name', 'Ustadz Quran')->firstOrFail();

    return [...$s, 'posA' => $posA, 'majelis' => $majelis, 'ketua' => $ketua, 'senior' => $akunSenior,
        'giliran' => UjianLisanGiliran::query()->where('ujian_lisan_majelis_id', $majelis->id)->with('peserta.santri')->orderBy('posisi')->get()];
}

it('menjalankan majelis: antrean, nilai rata-rata penguji, koreksi ketua, finalisasi, dan buka kembali', function () {
    $s = lisanJalanUji();
    [$g1, $g2, $g3] = $s['giliran']->all();
    $ketua = Actor::fromUser($s['ketua']);
    $anggota = Actor::fromUser($s['senior']);

    expect(TugasSaya::penguji($s['senior']))->toHaveCount(1)->and(TugasSaya::penguji($s['ketua'])[0]['ketua'])->toBeTrue();

    jalankan(UbahGiliran::class, $ketua, ['ujian_lisan_giliran_id' => $g1->id, 'aksi' => 'masuk']);
    expect(fn () => jalankan(UbahGiliran::class, $ketua, ['ujian_lisan_giliran_id' => $g1->id, 'aksi' => 'masuk']))->toThrow(ValidationException::class, 'tidak bisa');
    expect(fn () => jalankan(SimpanNilaiLisan::class, $ketua, ['ujian_lisan_giliran_id' => $g1->id, 'nilai' => ['lancar' => 9]]))->toThrow(ValidationException::class, '3–8');
    expect(fn () => jalankan(SimpanNilaiLisan::class, $ketua, ['ujian_lisan_giliran_id' => $g1->id, 'nilai' => ['hafalan' => 5]]))->toThrow(ValidationException::class, 'bukan bagian');

    jalankan(SimpanNilaiLisan::class, $ketua, ['ujian_lisan_giliran_id' => $g1->id, 'nilai' => ['lancar' => 7, 'tajwid' => 8]]);
    expect((float) $g1->fresh()->nilai)->toBe(75.0);
    jalankan(SimpanNilaiLisan::class, $anggota, ['ujian_lisan_giliran_id' => $g1->id, 'nilai' => ['lancar' => 6, 'tajwid' => 6]]);
    expect((float) $g1->fresh()->nilai_skala)->toBe(6.8)->and((float) $g1->fresh()->nilai)->toBe(68.0);

    // Penguji pos lain (Ustadzah Nahwu di A-02) tidak boleh menilai A-01.
    $lain = Actor::fromUser(User::query()->where('name', 'Ustadzah Nahwu')->firstOrFail());
    expect(fn () => jalankan(SimpanNilaiLisan::class, $lain, ['ujian_lisan_giliran_id' => $g1->id, 'nilai' => ['lancar' => 7]]))->toThrow(AuthorizationException::class);

    // Koreksi hanya ketua.
    expect(fn () => jalankan(KoreksiNilaiLisan::class, $anggota, ['ujian_lisan_giliran_id' => $g1->id, 'koreksi' => 7, 'alasan' => 'Tajwid bagus']))->toThrow(AuthorizationException::class);
    jalankan(KoreksiNilaiLisan::class, $ketua, ['ujian_lisan_giliran_id' => $g1->id, 'koreksi' => 7.2, 'alasan' => 'Bacaan ulang lebih baik']);
    expect((float) $g1->fresh()->nilai)->toBe(72.0)->and((float) $g1->fresh()->nilai_skala)->toBe(6.8);

    jalankan(UbahGiliran::class, $ketua, ['ujian_lisan_giliran_id' => $g1->id, 'aksi' => 'selesai']);
    jalankan(UbahGiliran::class, $ketua, ['ujian_lisan_giliran_id' => $g2->id, 'aksi' => 'absen', 'kehadiran' => 'izin']);
    jalankan(UbahGiliran::class, $ketua, ['ujian_lisan_giliran_id' => $g3->id, 'aksi' => 'masuk']);
    expect(fn () => jalankan(FinalkanMajelis::class, $ketua, ['ujian_lisan_majelis_id' => $s['majelis']->id]))->toThrow(ValidationException::class, '1 peserta hadir belum bernilai');
    jalankan(UbahGiliran::class, $ketua, ['ujian_lisan_giliran_id' => $g3->id, 'aksi' => 'selesai']);
    jalankan(SimpanNilaiLisan::class, $ketua, ['ujian_lisan_giliran_id' => $g3->id, 'nilai' => ['lancar' => 5, 'tajwid' => 5]]);

    expect(fn () => jalankan(FinalkanMajelis::class, $anggota, ['ujian_lisan_majelis_id' => $s['majelis']->id]))->toThrow(AuthorizationException::class);
    jalankan(FinalkanMajelis::class, $ketua, ['ujian_lisan_majelis_id' => $s['majelis']->id]);
    expect($g2->fresh()->kehadiran)->toBe(KehadiranUjian::Izin)
        ->and(fn () => jalankan(SimpanNilaiLisan::class, $ketua, ['ujian_lisan_giliran_id' => $g3->id, 'nilai' => ['lancar' => 6]]))->toThrow(ValidationException::class, 'sudah difinalkan');

    expect(fn () => jalankan(BukaMajelis::class, $ketua, ['ujian_lisan_majelis_id' => $s['majelis']->id, 'alasan' => 'Salah input nilai']))->toThrow(AuthorizationException::class);
    jalankan(BukaMajelis::class, Actor::system(), ['ujian_lisan_majelis_id' => $s['majelis']->id, 'alasan' => 'Salah input nilai']);
    expect($s['majelis']->fresh()->final_pada)->toBeNull();
});

it('menjalankan Mode Penguji di HP: hanya penguji yang bertugas, selesai lalu memanggil antrean berikutnya', function () {
    $s = lisanJalanUji();
    [$g1, $g2] = $s['giliran']->all();

    masukSebagai(User::query()->where('name', 'Ustadzah Nahwu')->firstOrFail());
    $this->get(route('tugas-ujian.majelis', $s['majelis']->id))->assertForbidden();

    masukSebagai($s['ketua']);
    $this->get(route('tugas-ujian.daftar'))->assertOk()->assertSee('A-01')->assertSee('Buka Mode Penguji');
    jalankan(UbahGiliran::class, Actor::fromUser($s['ketua']), ['ujian_lisan_giliran_id' => $g1->id, 'aksi' => 'masuk']);

    Livewire::test(ModePenguji::class, ['majelis' => $s['majelis']->id])->assertOk()->assertSee('الطلاقة')
        ->set("nilai.{$g1->id}.lancar", 8)->set("nilai.{$g1->id}.tajwid", 7)
        ->call('simpan', $g1->id, true)->assertSee('Finalkan majelis');

    expect((float) $g1->fresh()->nilai)->toBe(75.0)->and($g1->fresh()->status)->toBe(StatusGiliran::Selesai)
        ->and($g2->fresh()->status)->toBe(StatusGiliran::Dipanggil);

    // Santri senior juga masuk lewat penugasan, tanpa akses panel.
    masukSebagai($s['senior']);
    Livewire::test(ModePenguji::class, ['majelis' => $s['majelis']->id])->assertOk()->assertDontSee('Finalkan majelis');
});

it('menyajikan layar ruang tunggu tanpa data pribadi, info giliran portal, impor rekap, dan halaman panel', function () {
    $s = lisanJalanUji();
    $nama = $s['giliran'][0]->peserta->santri->nama;

    jalankan(PutarTokenLayar::class, Actor::system(), ['ujian_event_id' => $s['event']->id]);
    $token = $s['event']->fresh()->layar_token;
    expect($token)->toHaveLength(40);

    $this->get(route('layar.lisan', $token))->assertOk()->assertSee('A-01')->assertDontSee($nama)->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $this->getJson(route('layar.lisan.data', $token))->assertOk()->assertJsonPath('pos.0.pos', 'A-01')->assertJsonPath('pos.0.berikut', 1)->assertDontSee($nama);
    $this->get('/layar/lisan/'.str_repeat('x', 40))->assertNotFound();
    $s['event']->forceFill(['status' => 'koreksi'])->save();
    $this->get(route('layar.lisan', $token))->assertNotFound();
    $s['event']->forceFill(['status' => 'berlangsung'])->save();

    $santri = Santri::query()->findOrFail($s['giliran'][1]->peserta->santri_id);
    expect(UjianSantri::untuk($santri)['lisan'])->toHaveCount(1)
        ->and(UjianSantri::untuk($santri)['lisan'][0])->toMatchArray(['pos' => 'A-01', 'nomor' => 2]);

    // Impor rekap kertas untuk majelis putri.
    $putri = UjianLisanMajelis::query()->where('ujian_lisan_pos_id', '!=', $s['posA']->id)->firstOrFail();
    $gp = UjianLisanGiliran::query()->where('ujian_lisan_majelis_id', $putri->id)->with('peserta')->orderBy('posisi')->get();
    $berkas = xlsxUji([['No Peserta', 'Nilai'], [$gp[0]->peserta->no_peserta, '7,5'], [$gp[1]->peserta->no_peserta, null]]);
    $r = jalankan(ImporRekapLisan::class, Actor::system(), ['ujian_lisan_majelis_id' => $putri->id, 'berkas' => $berkas]);
    expect($r->data['diubah'])->toBe(1)->and((float) $gp[0]->fresh()->nilai)->toBe(75.0)->and($gp[0]->fresh()->alasan_koreksi)->toBe('Impor rekap');
    $salah = xlsxUji([['No Peserta', 'Nilai'], [$s['giliran'][0]->peserta->no_peserta, 7]]);
    expect(fn () => jalankan(ImporRekapLisan::class, Actor::system(), ['ujian_lisan_majelis_id' => $putri->id, 'berkas' => $salah]))->toThrow(ValidationException::class, 'bukan anggota');

    masukSebagai(pengguna('admin_unit', [$s['j']['tmi']->id]));
    Livewire::test(PelaksanaanLisanEvent::class, ['record' => $s['event']->id])->assertOk()->assertSee('A-02')
        ->call('pilih', $putri->id)->assertSee('Rekap A-02')->assertSee('Baik')
        ->callAction('finalkan', arguments: ['id' => $putri->id])->assertHasNoActionErrors();
    expect($putri->fresh()->final_pada)->not->toBeNull()->and($gp[1]->fresh()->kehadiran)->toBe(KehadiranUjian::Alpa);
});
