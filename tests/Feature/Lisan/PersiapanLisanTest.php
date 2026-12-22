<?php

use App\Actions\Lisan\AturUjianLisan;
use App\Actions\Lisan\PindahKelompok;
use App\Actions\Lisan\SimpanPenguji;
use App\Actions\Lisan\SimpanPosLisan;
use App\Actions\Lisan\SusunKelompok;
use App\Actions\Lisan\SusunPengujiOtomatis;
use App\Actions\Lisan\SusunRotasi;
use App\Actions\Ujian\DaftarkanPesertaEvent;
use App\Agent\Actor;
use App\Enums\PeranPenguji;
use App\Enums\RumpunMapel;
use App\Enums\StatusGiliran;
use App\Filament\Resources\UjianEvent\Pages\PersiapanLisanEvent;
use App\Models\Pegawai;
use App\Models\Ruang;
use App\Models\UjianEventPeserta;
use App\Models\UjianLisanGiliran;
use App\Models\UjianLisanKelompok;
use App\Models\UjianLisanMajelis;
use App\Models\UjianLisanPenguji;
use App\Models\UjianLisanPos;
use App\Queries\Ujian\RadarUjian;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/* Tahap 12C-2 (7/11): persiapan ujian lisan — pengaturan, template, pos, kelompok, rotasi, penguji. */

afterEach(fn () => Carbon::setTestNow());

it('menyusun persiapan lisan: pengaturan, pos berkode, kelompok merata, rotasi Latin square, dan penguji', function () {
    $s = lisanUji();
    $e = $s['event']->id;
    $sys = Actor::system();

    expect(fn () => jalankan(AturUjianLisan::class, $sys, ['ujian_event_id' => $e, 'hari' => ['2026-12-25'], 'slot' => [['mulai' => '07:30', 'selesai' => '09:00']], 'jeda_menit' => 2]))
        ->toThrow(ValidationException::class, 'di luar rentang');
    expect(fn () => jalankan(AturUjianLisan::class, $sys, ['ujian_event_id' => $e, 'hari' => ['2026-12-14'], 'jeda_menit' => 2,
        'slot' => [['mulai' => '07:30', 'selesai' => '09:00'], ['mulai' => '09:02', 'selesai' => '10:00']]]))->toThrow(ValidationException::class, 'minimal 5 menit');
    jalankan(AturUjianLisan::class, $sys, ['ujian_event_id' => $e, 'hari' => ['2026-12-16', '2026-12-14'], 'jeda_menit' => 2,
        'slot' => [['mulai' => '07:30', 'selesai' => '09:00'], ['mulai' => '09:30', 'selesai' => '11:00']]]);

    $ruang = Ruang::query()->create(['kode' => 'L1', 'nama' => 'Lab 1']);
    $pos = [];
    foreach ([['QRN', 'L'], ['QRN', 'P'], ['NHW', 'L'], ['NHW', 'P']] as [$m, $jk]) {
        $pos[] = jalankan(SimpanPosLisan::class, $sys, ['ujian_event_id' => $e, 'mapel_id' => $s['mapel'][$m]->id, 'jk' => $jk, 'ruang_id' => $ruang->id,
            'maks_penguji' => 2, 'menit' => 10, 'per_giliran' => 1, 'ujian_lisan_template_id' => $s['tpl']])->data['kode'];
    }
    expect($pos)->toBe(['A-01', 'A-02', 'B-01', 'B-02']);
    expect(fn () => jalankan(SimpanPosLisan::class, $sys, ['ujian_event_id' => $e, 'mapel_id' => $s['mapel']['QRN']->id, 'jk' => 'L',
        'maks_penguji' => 2, 'menit' => 10, 'per_giliran' => 1, 'ujian_lisan_template_id' => $s['tpl']]))->toThrow(ValidationException::class, 'sudah punya pos');
    $asing = mapelRumpun($s['j']['tmi'], RumpunMapel::KepesantrenanTmi, 'XXX');
    expect(fn () => jalankan(SimpanPosLisan::class, $sys, ['ujian_event_id' => $e, 'mapel_id' => $asing->id, 'jk' => 'L',
        'maks_penguji' => 2, 'menit' => 10, 'per_giliran' => 1, 'ujian_lisan_template_id' => $s['tpl']]))->toThrow(ValidationException::class, 'tidak diajarkan');

    jalankan(SusunKelompok::class, $sys, ['ujian_event_id' => $e, 'ukuran' => 2]);
    $kel = UjianLisanKelompok::query()->where('ujian_event_id', $e)->withCount('peserta')->orderBy('urutan')->get();
    expect($kel->pluck('nama')->all())->toBe(['Putra 1', 'Putra 2', 'Putri 1'])
        ->and($kel->pluck('peserta_count')->all())->toBe([2, 1, 2]);

    $r = jalankan(SusunRotasi::class, $sys, ['ujian_event_id' => $e]);
    expect($r->data)->toBe(['majelis' => 6, 'putaran' => 2])
        ->and(UjianLisanGiliran::query()->count())->toBe(10)
        ->and(UjianLisanMajelis::query()->where('ujian_event_id', $e)->pluck('tanggal')->map->toDateString()->unique()->values()->all())->toBe(['2026-12-14']);
    foreach ($kel as $k) {
        $m = UjianLisanMajelis::query()->where('ujian_lisan_kelompok_id', $k->id)->get();
        expect($m->pluck('ujian_lisan_pos_id')->duplicates())->toBeEmpty()->and($m->pluck('sesi_ke')->duplicates())->toBeEmpty();
    }

    // Pindah ke kelompok sejenis: giliran ikut; lintas putra/putri ditolak.
    $putra = UjianEventPeserta::query()->where('lisan_kelompok_id', $kel[0]->id)->first();
    jalankan(PindahKelompok::class, $sys, ['ujian_event_id' => $e, 'ujian_event_peserta_id' => $putra->id, 'ujian_lisan_kelompok_id' => $kel[1]->id]);
    expect(UjianLisanGiliran::query()->where('ujian_event_peserta_id', $putra->id)->with('majelis')->get()->pluck('majelis.ujian_lisan_kelompok_id')->unique()->all())->toBe([$kel[1]->id])
        ->and(UjianLisanGiliran::query()->count())->toBe(10);
    expect(fn () => jalankan(PindahKelompok::class, $sys, ['ujian_event_id' => $e, 'ujian_event_peserta_id' => $putra->id, 'ujian_lisan_kelompok_id' => $kel[2]->id]))
        ->toThrow(ValidationException::class, 'putra/putri');

    // Penguji: peserta tidak boleh menguji; otomatis mengisi semua pos dengan ketua, pengampu dulu.
    $posA = UjianLisanPos::query()->where('kode', 'A-01')->first();
    expect(fn () => jalankan(SimpanPenguji::class, $sys, ['ujian_event_id' => $e, 'ujian_lisan_pos_id' => $posA->id, 'tanggal' => '2026-12-14', 'peran' => 'anggota', 'santri_id' => $putra->santri_id]))
        ->toThrow(ValidationException::class, 'peserta tidak boleh');
    $senior = santriUji($s['j']['tmi'], null, ['jk' => 'L']);
    jalankan(SimpanPenguji::class, $sys, ['ujian_event_id' => $e, 'ujian_lisan_pos_id' => $posA->id, 'tanggal' => '2026-12-14', 'peran' => 'anggota', 'santri_id' => $senior->id]);
    expect(fn () => jalankan(SimpanPenguji::class, $sys, ['ujian_event_id' => $e, 'ujian_lisan_pos_id' => $posA->id, 'tanggal' => '2026-12-14', 'peran' => 'anggota', 'santri_id' => $senior->id]))
        ->toThrow(ValidationException::class, 'sudah menguji');

    $o = jalankan(SusunPengujiOtomatis::class, $sys, ['ujian_event_id' => $e]);
    $semua = UjianLisanPenguji::query()->with('pegawai.user')->get();
    expect($o->data['ditambah'])->toBeGreaterThan(0)
        ->and($semua->where('ujian_lisan_pos_id', $posA->id)->count())->toBe(2)
        ->and($semua->where('ujian_lisan_pos_id', $posA->id)->firstWhere('peran', PeranPenguji::Ketua)->pegawai->user->name)->toBe('Ustadz Quran')
        ->and($semua->groupBy('ujian_lisan_pos_id')->every(fn ($d) => $d->contains('peran', PeranPenguji::Ketua)))->toBeTrue()
        ->and($semua->whereNotNull('pegawai_id')->groupBy(fn ($u) => $u->tanggal->toDateString())->every(fn ($d) => $d->pluck('pegawai_id')->duplicates()->isEmpty()))->toBeTrue();

    // Setelah penilaian berjalan, kelompok & rotasi terkunci.
    UjianLisanGiliran::query()->first()->update(['status' => StatusGiliran::Dipanggil]);
    expect(fn () => jalankan(SusunKelompok::class, $sys, ['ujian_event_id' => $e, 'ukuran' => 3]))->toThrow(ValidationException::class, 'sudah berjalan');
    expect(fn () => jalankan(SusunRotasi::class, $sys, ['ujian_event_id' => $e]))->toThrow(ValidationException::class, 'sudah berjalan');
});

it('menolak rotasi bila hari ujian lisan tidak cukup', function () {
    $s = lisanUji();
    $e = $s['event']->id;
    jalankan(AturUjianLisan::class, Actor::system(), ['ujian_event_id' => $e, 'hari' => ['2026-12-14'], 'jeda_menit' => 2, 'slot' => [['mulai' => '07:30', 'selesai' => '09:00']]]);
    foreach (['QRN', 'NHW'] as $m) {
        jalankan(SimpanPosLisan::class, Actor::system(), ['ujian_event_id' => $e, 'mapel_id' => $s['mapel'][$m]->id, 'jk' => 'L',
            'maks_penguji' => 1, 'menit' => 10, 'per_giliran' => 1, 'ujian_lisan_template_id' => $s['tpl']]);
    }
    jalankan(SusunKelompok::class, Actor::system(), ['ujian_event_id' => $e, 'ukuran' => 5]);

    expect(fn () => jalankan(SusunRotasi::class, Actor::system(), ['ujian_event_id' => $e]))->toThrow(ValidationException::class, 'Rotasi butuh 2 sesi');
});

it('menampilkan halaman persiapan lisan untuk admin unit', function () {
    $s = lisanUji();
    jalankan(SimpanPosLisan::class, Actor::system(), ['ujian_event_id' => $s['event']->id, 'mapel_id' => $s['mapel']['QRN']->id, 'jk' => 'L',
        'maks_penguji' => 2, 'menit' => 10, 'per_giliran' => 1, 'ujian_lisan_template_id' => $s['tpl']]);
    jalankan(SusunKelompok::class, Actor::system(), ['ujian_event_id' => $s['event']->id, 'ukuran' => 3]);
    masukSebagai(pengguna('admin_unit', [$s['j']['tmi']->id]));

    Livewire::test(PersiapanLisanEvent::class, ['record' => $s['event']->id])->assertOk()
        ->assertSee('A-01')->assertSee('Putra 1')->assertSee('الطلاقة')->assertSee('Rotasi belum disusun')
        ->callAction('rotasi')->assertHasNoActionErrors()
        ->assertSee('Isi otomatis');
});

it('tidak menugasi penguji yang pada jam yang sama bertugas di event lain', function () {
    $s = lisanUji();
    $sys = Actor::system();
    $atur = fn (int $e, string $kode) => [
        jalankan(AturUjianLisan::class, $sys, ['ujian_event_id' => $e, 'hari' => ['2026-12-14'], 'jeda_menit' => 2, 'slot' => [['mulai' => '07:30', 'selesai' => '11:00']]]),
        jalankan(SimpanPosLisan::class, $sys, ['ujian_event_id' => $e, 'mapel_id' => $s['mapel'][$kode]->id, 'jk' => 'L', 'maks_penguji' => 1, 'menit' => 10, 'per_giliran' => 1, 'ujian_lisan_template_id' => $s['tpl']]),
        jalankan(SusunKelompok::class, $sys, ['ujian_event_id' => $e, 'ukuran' => 5]),
        jalankan(SusunRotasi::class, $sys, ['ujian_event_id' => $e]),
    ];

    // Event lain di hari yang sama: Ustadz Quran sudah menjadi ketua penguji di sana.
    $lain = eventTulisUji($s['j'], ['moda_utama' => 'lisan', 'nama' => 'Syafahi Kedua'])->id;
    jalankan(DaftarkanPesertaEvent::class, $sys, ['ujian_event_id' => $lain]);
    $atur($lain, 'NHW');
    $quran = Pegawai::query()->whereHas('user', fn ($q) => $q->where('name', 'Ustadz Quran'))->sole();
    jalankan(SimpanPenguji::class, $sys, ['ujian_event_id' => $lain, 'ujian_lisan_pos_id' => UjianLisanPos::query()->where('ujian_event_id', $lain)->value('id'),
        'tanggal' => '2026-12-14', 'peran' => 'ketua', 'pegawai_id' => $quran->id]);

    $e = $s['event']->id;
    $atur($e, 'QRN');
    jalankan(SusunPengujiOtomatis::class, $sys, ['ujian_event_id' => $e]);

    expect(UjianLisanPenguji::query()->whereHas('pos', fn ($q) => $q->where('ujian_event_id', $e))->pluck('pegawai_id')->all())->not->toContain($quran->id)
        ->and(array_column(RadarUjian::untuk($s['event']->refresh()), 'kode'))->not->toContain('PENGUJI_DOBEL');
});
