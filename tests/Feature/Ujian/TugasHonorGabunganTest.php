<?php

use App\Actions\Lisan\AturUjianLisan;
use App\Actions\Lisan\BukaMajelis;
use App\Actions\Lisan\FinalkanMajelis;
use App\Actions\Lisan\KoreksiNilaiLisan;
use App\Actions\Lisan\SimpanPosLisan;
use App\Actions\Lisan\SusunKelompok;
use App\Actions\Lisan\SusunRotasi;
use App\Actions\Ujian\AturHonor;
use App\Actions\Ujian\IsiTugasOtomatis;
use App\Actions\Ujian\SimpanKepanitiaan;
use App\Actions\Ujian\SimpanPetugas;
use App\Actions\Ujian\SimpanTugas;
use App\Actions\Ujian\SinkronNilaiGabungan;
use App\Agent\Actor;
use App\Enums\KehadiranUjian;
use App\Enums\StatusGiliran;
use App\Filament\Resources\UjianEvent\Pages\NilaiGabunganEvent;
use App\Filament\Resources\UjianEvent\Pages\TugasHonorEvent;
use App\Models\KomponenNilai;
use App\Models\Nilai;
use App\Models\Pegawai;
use App\Models\UjianLisanGiliran;
use App\Models\UjianLisanMajelis;
use App\Models\UjianNilaiGabungan;
use App\Models\UjianSesiPengawas;
use App\Models\UjianTugasPetugas;
use App\Queries\Ujian\EstimasiHonor;
use App\Queries\Ujian\GabunganNilai;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/* Tahap 12C-2 (9/11): tugas ujian merata, estimasi honor + draf RAB, sinkron nilai gabungan ke lembar nilai. */

afterEach(fn () => Carbon::setTestNow());

it('membagi tugas ujian merata, menolak santri peserta, dan menghitung estimasi honor tanpa jurnal', function () {
    $s = lisanUji();
    $e = $s['event']->id;
    $sys = Actor::system();
    $pegawai = Pegawai::query()->pluck('id')->all();

    expect(fn () => jalankan(SimpanTugas::class, $sys, ['ujian_event_id' => $e, 'nama' => 'Konsumsi', 'kebutuhan' => ['2027-01-05' => 1]]))
        ->toThrow(ValidationException::class, 'di luar rentang');
    $t = jalankan(SimpanTugas::class, $sys, ['ujian_event_id' => $e, 'nama' => 'Konsumsi', 'kebutuhan' => ['2026-12-14' => 2, '2026-12-15' => 1, '2026-12-16' => 0]])->data['id'];

    $peserta = $s['event']->peserta()->first();
    expect(fn () => jalankan(SimpanPetugas::class, $sys, ['ujian_event_id' => $e, 'ujian_tugas_id' => $t, 'tanggal' => '2026-12-14', 'santri_id' => $peserta->santri_id]))
        ->toThrow(ValidationException::class, 'peserta event');
    jalankan(SimpanPetugas::class, $sys, ['ujian_event_id' => $e, 'ujian_tugas_id' => $t, 'tanggal' => '2026-12-14', 'nama_lain' => 'Bu Kantin']);
    expect(fn () => jalankan(SimpanPetugas::class, $sys, ['ujian_event_id' => $e, 'ujian_tugas_id' => $t, 'tanggal' => '2026-12-16', 'nama_lain' => 'Bu Kantin']))
        ->toThrow(ValidationException::class, 'tidak dijadwalkan');

    // Pengawas hari 14 (pegawai pertama) dilewati.
    UjianSesiPengawas::query()->create(['ujian_event_id' => $e, 'tanggal' => '2026-12-14', 'sesi_ke' => 1, 'pegawai_id' => $pegawai[0], 'status' => 'bertugas']);
    $r = jalankan(IsiTugasOtomatis::class, $sys, ['ujian_event_id' => $e]);
    $hari14 = UjianTugasPetugas::query()->whereDate('tanggal', '2026-12-14')->get();
    expect($r->data['ditambah'])->toBe(2)->and($hari14)->toHaveCount(2)
        ->and($hari14->pluck('pegawai_id')->filter()->all())->not->toContain($pegawai[0]);

    jalankan(SimpanKepanitiaan::class, $sys, ['ujian_event_id' => $e, 'panitia' => [['pegawai_id' => $pegawai[0], 'jabatan' => 'Ketua']]]);
    jalankan(AturHonor::class, $sys, ['ujian_event_id' => $e, 'tarif' => ['cadangan' => 50000, 'petugas' => 25000, 'panitia' => 150000],
        'rab_lain' => [['uraian' => 'Konsumsi penguji', 'volume' => 10, 'satuan' => 'kotak', 'harga' => 15000]]]);
    $h = EstimasiHonor::untuk($s['event']->fresh());
    expect($h['total_honor'])->toBe(50000 + 3 * 25000 + 150000)
        ->and($h['total_rab'])->toBe($h['total_honor'] + 150000)
        ->and(collect($h['baris'])->firstWhere('nama', 'Bu Kantin')['jumlah'])->toBe(25000)
        ->and(DB::table('jurnal')->count())->toBe(0);

    expect(fn () => jalankan(AturHonor::class, pengguna('ustadz', [$s['j']['tmi']->id]), ['ujian_event_id' => $e, 'tarif' => [], 'rab_lain' => []]))->toThrow(AuthorizationException::class);

    masukSebagai(pengguna('admin_unit', [$s['j']['tmi']->id]));
    Livewire::test(TugasHonorEvent::class, ['record' => $e])->assertOk()->assertSee('Konsumsi')->assertSee('Bu Kantin')
        ->set('tab', 'honor')->assertSee('Estimasi bruto')->assertSee('Konsumsi penguji');
});

it('mengirim nilai gabungan hanya bila lengkap dan menolak lembar yang sudah final', function () {
    $s = lisanUji();
    $e = $s['event']->id;
    jalankan(AturUjianLisan::class, Actor::system(), ['ujian_event_id' => $e, 'hari' => ['2026-12-14'], 'jeda_menit' => 2, 'slot' => [['mulai' => '07:30', 'selesai' => '11:00']]]);
    foreach (['L', 'P'] as $jk) {
        jalankan(SimpanPosLisan::class, Actor::system(), ['ujian_event_id' => $e, 'mapel_id' => $s['mapel']['QRN']->id, 'jk' => $jk,
            'maks_penguji' => 1, 'menit' => 10, 'per_giliran' => 1, 'ujian_lisan_template_id' => $s['tpl']]);
    }
    jalankan(SusunKelompok::class, Actor::system(), ['ujian_event_id' => $e, 'ukuran' => 5]);
    jalankan(SusunRotasi::class, Actor::system(), ['ujian_event_id' => $e]);
    $s['event']->forceFill(['status' => 'berlangsung'])->save();

    foreach (KomponenNilai::BAWAAN as $i => $k) {
        KomponenNilai::query()->firstOrCreate(['unit_id' => $s['j']['tmi']->id, 'kode' => $k['kode']], [...$k, 'urutan' => $i + 1, 'is_aktif' => true]);
    }
    $komponen = KomponenNilai::query()->where('unit_id', $s['j']['tmi']->id)->where('kode', 'pas')->value('id')
        ?? KomponenNilai::query()->where('unit_id', $s['j']['tmi']->id)->value('id');

    $giliran = UjianLisanGiliran::query()->orderBy('id')->get();
    foreach ($giliran as $i => $g) {
        if ($i === 0) {
            continue; // satu peserta putra belum dinilai → belum lengkap
        }
        jalankan(KoreksiNilaiLisan::class, Actor::system(), ['ujian_lisan_giliran_id' => $g->id, 'koreksi' => 7.5, 'alasan' => 'Rekap uji']);
        $g->refresh()->update(['kehadiran' => KehadiranUjian::Hadir, 'status' => StatusGiliran::Selesai]);
    }

    $pratinjau = GabunganNilai::hitung($s['event']);
    expect($pratinjau)->toHaveCount(1)->and($pratinjau[0]['moda'])->toBe(['lisan'])
        ->and($pratinjau[0]['catatan'])->toBe(['Ada majelis lisan yang belum final.'])
        ->and(collect($pratinjau[0]['baris'])->whereNotNull('gabungan'))->toHaveCount(0);

    // Hanya majelis putri yang difinalkan.
    $putri = UjianLisanMajelis::query()->whereHas('kelompok', fn ($q) => $q->where('jk', 'P'))->firstOrFail();
    jalankan(FinalkanMajelis::class, Actor::system(), ['ujian_lisan_majelis_id' => $putri->id]);

    expect(fn () => jalankan(SinkronNilaiGabungan::class, pengguna('admin_unit', [$s['j']['tmi']->id]), ['ujian_event_id' => $e, 'bobot' => ['tulis' => 60, 'lisan' => 40, 'cbt' => 0], 'komponen_nilai_id' => $komponen]))
        ->toThrow(AuthorizationException::class);
    $r = jalankan(SinkronNilaiGabungan::class, Actor::system(), ['ujian_event_id' => $e, 'bobot' => ['tulis' => 60, 'lisan' => 40, 'cbt' => 0], 'komponen_nilai_id' => $komponen]);

    expect($r->data['terkirim'])->toBe(2)->and(UjianNilaiGabungan::query()->count())->toBe(2)
        ->and((float) Nilai::query()->where('komponen_nilai_id', $komponen)->first()->angka)->toBe(75.0)
        ->and(UjianLisanGiliran::query()->whereNotNull('dikirim_ke_nilai_pada')->count())->toBe(2)
        ->and(fn () => jalankan(BukaMajelis::class, Actor::system(), ['ujian_lisan_majelis_id' => $putri->id, 'alasan' => 'Salah input']))
        ->toThrow(ValidationException::class, 'sudah dikirim');

    masukSebagai(pengguna('wakil_kurikulum', [$s['j']['tmi']->id]));
    Livewire::test(NilaiGabunganEvent::class, ['record' => $e])->assertOk()->assertSee('Belum lengkap')->assertSee('75,0');
});
