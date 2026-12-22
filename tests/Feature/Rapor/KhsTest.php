<?php

use App\Actions\Akademik\Nilai\FinalkanNilai;
use App\Actions\Akademik\Nilai\SimpanNilai;
use App\Actions\Lisan\AturUjianLisan;
use App\Actions\Lisan\FinalkanMajelis;
use App\Actions\Lisan\KoreksiNilaiLisan;
use App\Actions\Lisan\SimpanPosLisan;
use App\Actions\Lisan\SimpanTemplateLisan;
use App\Actions\Lisan\SusunKelompok;
use App\Actions\Lisan\SusunRotasi;
use App\Actions\Rapor\AturPengaturanKhs;
use App\Actions\Ujian\AturRuangEvent;
use App\Actions\Ujian\DaftarkanPesertaEvent;
use App\Actions\Ujian\KunciNilaiTulis;
use App\Actions\Ujian\SimpanJadwalTulis;
use App\Actions\Ujian\SimpanNilaiTulis;
use App\Actions\Ujian\SinkronNilaiGabungan;
use App\Agent\Actor;
use App\Agent\Channel;
use App\Agent\Risk;
use App\Enums\KehadiranUjian;
use App\Enums\RumpunMapel;
use App\Enums\Semester;
use App\Enums\StatusGiliran;
use App\Models\AbsensiHarian;
use App\Models\AuditLog;
use App\Models\KomponenNilai;
use App\Models\MapelKelas;
use App\Models\Penilaian;
use App\Models\Ruang;
use App\Models\UjianEventPeserta;
use App\Models\UjianLisanGiliran;
use App\Models\UjianLisanMajelis;
use App\Queries\Akademik\DataRapor;
use App\Queries\Akademik\LembarNilai;
use App\Queries\Ujian\GabunganNilai;
use App\Support\Akademik\HitungKhs;
use App\Support\Akademik\PenulisNilai;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/* Tahap 12D-1 (3/8): KHS berbobot rombel pondok = angka rapor; gerbang audit nilai Syafahi 12C-2 (D-166, D-167). */

function komponenBawaan(int $unitId): array
{
    foreach (KomponenNilai::BAWAAN as $i => $k) {
        KomponenNilai::query()->firstOrCreate(['unit_id' => $unitId, 'kode' => $k['kode']], [...$k, 'urutan' => $i + 1, 'is_aktif' => true]);
    }

    return KomponenNilai::query()->where('unit_id', $unitId)->pluck('id', 'kode')->map(fn ($id): int => (int) $id)->all();
}

/** Rombel pondok berisi dua santri + satu mapel kepesantrenan. */
function khsKelas(): array
{
    hariUji();
    $j = duaJalurUji();
    $s = [santriUji($j['tmi'], $j['biasa'], ['nama' => 'Ahmad']), santriUji($j['tmi'], $j['biasa'], ['nama' => 'Budi'])];
    $mapel = mapelRumpun($j['tmi'], RumpunMapel::KepesantrenanTmi, 'IML', ['nama' => "Al-Imla'"]);
    $mk = MapelKelas::query()->create(['kelas_id' => $j['biasa']->id, 'mapel_id' => $mapel->id, 'jam_per_minggu' => 2]);

    return ['j' => $j, 'santri' => $s, 'mk' => $mk, 'komponen' => komponenBawaan($j['tmi']->id)];
}

function isiKhs(array $k, int $santri, array $angka): void
{
    $entri = [];

    foreach ($angka as $kode => $n) {
        $entri[] = ['santri_id' => $k['santri'][$santri]->id, 'komponen_nilai_id' => $k['komponen'][$kode], 'angka' => $n];
    }

    jalankan(SimpanNilai::class, Actor::system(), ['mapel_kelas_id' => $k['mk']->id, 'semester' => 1, 'entri' => $entri]);
}

it('menghitung contoh KHS Al-Imla\' = 71,9 dengan sumbangan per komponen', function () {
    $h = HitungKhs::akhir(['ph' => 70, 'nk' => 90, 'asts' => 67, 'asas' => 72], HitungKhs::BOBOT_BAWAAN);

    expect($h['sumbangan'])->toBe(['ph' => 14.0, 'nk' => 9.0, 'asts' => 20.1, 'asas' => 28.8])
        ->and($h['akhir'])->toBe(71.9)
        ->and(HitungKhs::akhir(['ph' => null, 'nk' => 100, 'asts' => 80, 'asas' => 80], HitungKhs::BOBOT_BAWAAN)['akhir'])->toBe(66.0)
        ->and(fn () => HitungKhs::akhir(['ph' => 70, 'nk' => 90, 'asts' => 67, 'asas' => 101], HitungKhs::BOBOT_BAWAAN))->toThrow(InvalidArgumentException::class)
        ->and(fn () => HitungKhs::pastikanBobot(['ph' => 20, 'nk' => 10, 'asts' => 30, 'asas' => 30]))->toThrow(InvalidArgumentException::class);
});

it('rapor pondok memakai Nilai Akhir KHS dengan NK otomatis dari absensi', function () {
    $k = khsKelas();
    isiKhs($k, 0, ['harian' => 60, 'tugas' => 80, 'pts' => 67, 'pas' => 72]);

    // 20 hari tercatat, 2 alpa, 1 sakit (sakit tidak mengurangi) → NK 90.
    $tanggal = CarbonImmutable::parse('2026-08-03');
    for ($i = 0; $i < 20; $i++) {
        AbsensiHarian::query()->create(['unit_id' => $k['j']['tmi']->id, 'kelas_id' => $k['j']['biasa']->id, 'santri_id' => $k['santri'][0]->id,
            'tanggal' => $tanggal->addDays($i)->toDateString(), 'status' => match (true) {
                $i < 2 => 'alpa', $i === 2 => 'sakit', default => 'hadir'
            }]);
    }

    $baris = collect(app(LembarNilai::class)->untuk($k['mk'], Semester::Ganjil)['baris'])->keyBy('santri_id');
    $ahmad = $baris[$k['santri'][0]->id];

    expect($ahmad['khs']['mentah'])->toBe(['ph' => 70.0, 'nk' => 90.0, 'asts' => 67.0, 'asas' => 72.0])
        ->and($ahmad['khs']['nk_otomatis'])->toBeTrue()
        ->and($ahmad['akhir'])->toBe(71.9)->and($ahmad['rapor'])->toBe(71.9)->and($ahmad['tuntas'])->toBeTrue()
        ->and($baris[$k['santri'][1]->id]['akhir'])->toBeNull();

    $rekap = app(DataRapor::class)->kelas($k['j']['biasa'], Semester::Ganjil);
    $nilai = collect($rekap['santri'])->firstWhere('santri_id', $k['santri'][0]->id)['nilai'][$k['mk']->id];
    expect($nilai['nilai'])->toBe(71.9)->and($nilai['khs']['sumbangan']['asts'])->toBe(20.1);
});

it('NK tanpa absensi tidak dinilai dan bobotnya dibagi ulang; komponen kehadiran menimpa otomatis', function () {
    $k = khsKelas();
    isiKhs($k, 0, ['harian' => 80, 'tugas' => 80, 'pts' => 80, 'pas' => 80]);

    $b = app(LembarNilai::class)->untuk($k['mk'], Semester::Ganjil)['baris'][0];
    expect($b['akhir'])->toBe(80.0)->and($b['khs']['nk_dinilai'])->toBeFalse();

    KomponenNilai::query()->create(['unit_id' => $k['j']['tmi']->id, 'kode' => 'kehadiran', 'nama' => 'Kehadiran', 'bobot' => 0, 'urutan' => 9, 'is_aktif' => true]);
    $k['komponen'] = komponenBawaan($k['j']['tmi']->id);
    isiKhs($k, 0, ['kehadiran' => 50]);

    $b = app(LembarNilai::class)->untuk($k['mk'], Semester::Ganjil)['baris'][0];
    expect($b['khs']['mentah']['nk'])->toBe(50.0)->and($b['khs']['nk_otomatis'])->toBeFalse()->and($b['akhir'])->toBe(77.0);
});

it('pemetaan KHS menerima praktik/hafalan, menolak bobot ≠ 100 dan komponen ganda, serta memperingatkan komponen tak terpetakan', function () {
    $k = khsKelas();
    $unit = $k['j']['tmi']->id;
    $dasar = ['unit_id' => $unit, 'khs_bobot' => ['ph' => 20, 'nk' => 10, 'asts' => 30, 'asas' => 40]];

    expect(fn () => jalankan(AturPengaturanKhs::class, Actor::system(), [...$dasar, 'khs_bobot' => ['ph' => 20, 'nk' => 10, 'asts' => 30, 'asas' => 41],
        'khs_pemetaan' => ['ph' => ['harian'], 'nk' => [], 'asts' => ['pts'], 'asas' => ['pas']]]))->toThrow(ValidationException::class, 'harus 100%');
    expect(fn () => jalankan(AturPengaturanKhs::class, Actor::system(), [...$dasar,
        'khs_pemetaan' => ['ph' => ['harian'], 'nk' => [], 'asts' => ['pas'], 'asas' => ['pas']]]))->toThrow(ValidationException::class, 'sudah dipetakan');

    // Hafalan (nilai lisan/hafalan) ikut kolom ASAS; tugas sengaja tidak dipetakan.
    $r = jalankan(AturPengaturanKhs::class, Actor::system(), [...$dasar, 'khs_pemetaan' => ['ph' => ['harian'], 'nk' => [], 'asts' => ['pts'], 'asas' => ['pas', 'hafalan']]]);
    expect($r->warnings)->toContain('Komponen "tugas" aktif tetapi tidak dipetakan ke KHS: nilainya tidak ikut dihitung.')
        ->and(AuditLog::query()->where('action', app(AturPengaturanKhs::class)->key())->sole()->risk)->toBe(Risk::R2);

    isiKhs($k, 0, ['harian' => 70, 'tugas' => 100, 'pts' => 67, 'pas' => 60, 'hafalan' => 84]);
    $lembar = app(LembarNilai::class)->untuk($k['mk'], Semester::Ganjil);

    expect($lembar['baris'][0]['khs']['mentah']['asas'])->toBe(72.0)
        ->and($lembar['baris'][0]['khs']['mentah']['ph'])->toBe(70.0)
        ->and($lembar['khs']['tak_terpetakan'])->toBe(['Tugas']);
});

it('menolak nilai di luar 0–100 di semua jalur tulis', function () {
    $k = khsKelas();

    expect(fn () => isiKhs($k, 0, ['pas' => 101]))->toThrow(ValidationException::class);
    expect(fn () => app(PenulisNilai::class)->tulis($k['mk'], Semester::Ganjil, [
        ['santri_id' => $k['santri'][0]->id, 'komponen_nilai_id' => $k['komponen']['pas'], 'angka' => 101],
    ]))->toThrow(ValidationException::class, '0–100');
});

it('finalisasi membekukan bobot KHS sehingga perubahan pengaturan tidak menggeser nilai final', function () {
    $k = khsKelas();
    foreach ([0, 1] as $i) {
        isiKhs($k, $i, ['harian' => 70, 'tugas' => 70, 'pts' => 67, 'pas' => 72]);
    }

    jalankan(FinalkanNilai::class, Actor::system(), ['mapel_kelas_id' => $k['mk']->id, 'semester' => 1]);
    expect(Penilaian::query()->sole()->khs['bobot'])->toEqual(HitungKhs::BOBOT_BAWAAN);

    jalankan(AturPengaturanKhs::class, Actor::system(), ['unit_id' => $k['j']['tmi']->id, 'khs_bobot' => ['ph' => 10, 'nk' => 0, 'asts' => 40, 'asas' => 50],
        'khs_pemetaan' => ['ph' => ['harian', 'tugas'], 'nk' => [], 'asts' => ['pts'], 'asas' => ['pas']]]);

    // Bobot beku 20/10/30/40, tanpa absensi NK tidak dinilai → (70×20 + 67×30 + 72×40)/90 = 69,89 (bukan bobot baru 69,8).
    expect(app(LembarNilai::class)->untuk($k['mk'], Semester::Ganjil)['baris'][0]['akhir'])->toBe(69.89);
});

it('nilai Syafahi + Tahriri dan Syafahi murni hasil SinkronNilaiGabungan masuk kolom ASAS KHS dan menjadi angka rapor pondok', function () {
    hariUji();
    $j = duaJalurUji();
    foreach (['L', 'P'] as $jk) {
        santriUji($j['tmi'], $j['biasa'], ['jk' => $jk]);
    }
    $komponen = komponenBawaan($j['tmi']->id);
    $sys = Actor::system();

    $event = eventTulisUji($j, ['moda_utama' => 'campuran', 'nama' => 'ASAS Ganjil']); // jenis PAS → komponen pas
    $pengampu = ustadzUji($j['tmi'], 'Ustadz Fiqih');
    $fqh = mapelRumpun($j['tmi'], RumpunMapel::KepesantrenanTmi, 'FQH');
    $qrn = mapelRumpun($j['tmi'], RumpunMapel::KepesantrenanTmi, 'QRN');
    $mkFqh = MapelKelas::query()->create(['kelas_id' => $j['biasa']->id, 'mapel_id' => $fqh->id, 'pegawai_id' => $pengampu->id, 'jam_per_minggu' => 2]);
    $mkQrn = MapelKelas::query()->create(['kelas_id' => $j['biasa']->id, 'mapel_id' => $qrn->id, 'pegawai_id' => ustadzUji($j['tmi'], 'Ustadz Quran')->id, 'jam_per_minggu' => 2]);
    $ruang = [Ruang::query()->create(['kode' => 'R1', 'nama' => 'Ruang 1']), Ruang::query()->create(['kode' => 'R2', 'nama' => 'Ruang 2'])];
    jalankan(DaftarkanPesertaEvent::class, $sys, ['ujian_event_id' => $event->id]);
    jalankan(AturRuangEvent::class, $sys, ['ujian_event_id' => $event->id, 'ruang' => [
        ['ruang_id' => $ruang[0]->id, 'baris' => 1, 'kolom' => 2], ['ruang_id' => $ruang[1]->id, 'baris' => 1, 'kolom' => 2],
    ]]);
    $jadwal = jalankan(SimpanJadwalTulis::class, $sys, ['ujian_event_id' => $event->id, 'mapel_id' => $fqh->id, 'tingkat' => 4, 'tanggal' => '2026-12-15', 'sesi_ke' => 1])->data['id'];

    // Tahriri FQH: 80 dan 90, lalu dikunci.
    $peserta = UjianEventPeserta::query()->where('ujian_event_id', $event->id)->orderBy('no_peserta')->get();
    $guru = Actor::fromUser($pengampu->user, Channel::Web);
    jalankan(SimpanNilaiTulis::class, $guru, ['ujian_tulis_jadwal_id' => $jadwal, 'nilai' => [
        ['ujian_event_peserta_id' => $peserta[0]->id, 'nilai' => 80], ['ujian_event_peserta_id' => $peserta[1]->id, 'nilai' => 90],
    ]]);
    jalankan(KunciNilaiTulis::class, $guru, ['ujian_tulis_jadwal_id' => $jadwal]);

    // Syafahi FQH (gabungan) dan QRN (lisan murni).
    $tpl = jalankan(SimpanTemplateLisan::class, $sys, ['unit_id' => $j['tmi']->id, 'nama' => 'Syafahi', 'bahasa' => 'ar', 'skala_min' => 3, 'skala_maks' => 8,
        'aspek' => [['kode' => 'lancar', 'nama' => 'Kelancaran']], 'predikat' => [['min' => 0, 'nama' => 'Kurang'], ['min' => 7, 'nama' => 'Baik']]])->data['id'];
    jalankan(AturUjianLisan::class, $sys, ['ujian_event_id' => $event->id, 'hari' => ['2026-12-16', '2026-12-17'], 'jeda_menit' => 2, 'slot' => [['mulai' => '07:30', 'selesai' => '11:00']]]);
    foreach ([$fqh, $qrn] as $m) {
        foreach (['L', 'P'] as $jk) {
            jalankan(SimpanPosLisan::class, $sys, ['ujian_event_id' => $event->id, 'mapel_id' => $m->id, 'jk' => $jk,
                'maks_penguji' => 1, 'menit' => 10, 'per_giliran' => 1, 'ujian_lisan_template_id' => $tpl]);
        }
    }
    jalankan(SusunKelompok::class, $sys, ['ujian_event_id' => $event->id, 'ukuran' => 5]);
    jalankan(SusunRotasi::class, $sys, ['ujian_event_id' => $event->id]);
    $event->forceFill(['status' => 'berlangsung'])->save();

    foreach (UjianLisanGiliran::query()->orderBy('id')->get() as $i => $g) {
        jalankan(KoreksiNilaiLisan::class, $sys, ['ujian_lisan_giliran_id' => $g->id, 'koreksi' => $i % 2 === 0 ? 7.0 : 8.0, 'alasan' => 'Rekap uji']);
        $g->refresh()->update(['kehadiran' => KehadiranUjian::Hadir, 'status' => StatusGiliran::Selesai]);
    }
    foreach (UjianLisanMajelis::query()->get() as $m) {
        jalankan(FinalkanMajelis::class, $sys, ['ujian_lisan_majelis_id' => $m->id]);
    }

    $pratinjau = collect(GabunganNilai::hitung($event))->keyBy('mapel_kelas_id');
    expect($pratinjau[$mkFqh->id]['moda'])->toBe(['tulis', 'lisan'])
        ->and($pratinjau[$mkQrn->id]['moda'])->toBe(['lisan'])
        ->and(GabunganNilai::komponenTujuan($event))->toBe($komponen['pas']);

    // Tanpa komponen eksplisit → bawaan jenis event (PAS → pas = kolom ASAS).
    $r = jalankan(SinkronNilaiGabungan::class, $sys, ['ujian_event_id' => $event->id, 'bobot' => ['tulis' => 60, 'lisan' => 40, 'cbt' => 0]]);
    expect($r->data['terkirim'])->toBe(4)->and($r->data['ditolak'])->toBe([]);

    $rekap = app(DataRapor::class)->kelas($j['biasa'], Semester::Ganjil);

    foreach ([$mkFqh, $mkQrn] as $mk) {
        $lembar = app(LembarNilai::class)->untuk($mk, Semester::Ganjil);

        foreach ($pratinjau[$mk->id]['baris'] as $p) {
            $b = collect($lembar['baris'])->firstWhere('santri_id', $p['santri_id']);
            $harapan = HitungKhs::akhir(['ph' => null, 'nk' => null, 'asts' => null, 'asas' => $p['gabungan']], HitungKhs::BOBOT_BAWAAN)['akhir'];

            expect($p['gabungan'])->not->toBeNull()
                ->and($b['khs']['mentah']['asas'])->toBe($p['gabungan'])
                ->and($b['akhir'])->toBe($harapan)
                ->and(collect($rekap['santri'])->firstWhere('santri_id', $p['santri_id'])['nilai'][$mk->id]['nilai'])->toBe($harapan);
        }
    }
});
