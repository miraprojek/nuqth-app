<?php

use App\Actions\Akademik\BuatKomponenNilai;
use App\Actions\Akademik\HapusKomponenNilai;
use App\Actions\Akademik\Nilai\BukaKunciNilai;
use App\Actions\Akademik\Nilai\CatatRemedial;
use App\Actions\Akademik\Nilai\FinalkanNilai;
use App\Actions\Akademik\Nilai\SimpanNilai;
use App\Actions\Akademik\PasangKomponenBawaan;
use App\Actions\Akademik\UbahKomponenNilai;
use App\Agent\Actor;
use App\Agent\ResultStatus;
use App\Agent\Risk;
use App\Enums\Semester;
use App\Enums\StatusPenilaian;
use App\Models\AuditLog;
use App\Models\KomponenNilai;
use App\Models\Nilai;
use App\Models\Penilaian;
use App\Queries\Akademik\LembarNilai;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

beforeEach(fn () => hariUji());

it('memasang komponen bawaan secara idempoten dan menolak kode ganda', function () {
    $unit = unit('SMP', 'smp');

    expect(jalankan(PasangKomponenBawaan::class, admin(), ['unit_id' => $unit->id])->data['dibuat'])->toHaveCount(6)
        ->and(jalankan(PasangKomponenBawaan::class, admin(), ['unit_id' => $unit->id])->changedNothing())->toBeTrue();

    expect(fn () => jalankan(BuatKomponenNilai::class, admin(), ['unit_id' => $unit->id, 'kode' => 'pts', 'nama' => 'PTS lagi', 'bobot' => 10]))
        ->toThrow(ValidationException::class);
});

it('menghitung nilai akhir berbobot hanya dari komponen yang berlaku untuk kelompok mapel', function () {
    $k = kelasNilai(1);
    $c = $k['komponen'];
    $s = $k['santri'][0];

    // Diniyah: harian 20, tugas 15, pts 25, pas 30, hafalan 10 (praktik tidak berlaku).
    jalankan(SimpanNilai::class, admin(), ['mapel_kelas_id' => $k['mk']->id, 'semester' => 1, 'entri' => [
        ['santri_id' => $s->id, 'komponen_nilai_id' => $c['harian'], 'angka' => 80],
        ['santri_id' => $s->id, 'komponen_nilai_id' => $c['tugas'], 'angka' => 90],
        ['santri_id' => $s->id, 'komponen_nilai_id' => $c['pts'], 'angka' => 70],
        ['santri_id' => $s->id, 'komponen_nilai_id' => $c['pas'], 'angka' => 75.5],
        ['santri_id' => $s->id, 'komponen_nilai_id' => $c['hafalan'], 'angka' => 100],
    ]]);

    $lembar = app(LembarNilai::class)->untuk($k['mk'], Semester::Ganjil);
    $baris = $lembar['baris'][0];

    // (80×20 + 90×15 + 70×25 + 75,5×30 + 100×10) ÷ 100 = 79,65
    expect(array_column($lembar['komponen'], 'kode'))->not->toContain('praktik')
        ->and($baris['akhir'])->toBe(79.65)
        ->and($baris['lengkap'])->toBeTrue()
        ->and($baris['tuntas'])->toBeTrue();
});

it('menolak komponen yang tidak berlaku, santri di luar kelas, dan angka di luar 0–100', function () {
    $k = kelasNilai(1);
    $lain = santriUji($k['unit']);

    expect(fn () => jalankan(SimpanNilai::class, admin(), ['mapel_kelas_id' => $k['mk']->id, 'semester' => 1, 'entri' => [
        ['santri_id' => $k['santri'][0]->id, 'komponen_nilai_id' => $k['komponen']['praktik'], 'angka' => 80],
    ]]))->toThrow(ValidationException::class);

    expect(fn () => jalankan(SimpanNilai::class, admin(), ['mapel_kelas_id' => $k['mk']->id, 'semester' => 1, 'entri' => [
        ['santri_id' => $lain->id, 'komponen_nilai_id' => $k['komponen']['pts'], 'angka' => 80],
    ]]))->toThrow(ValidationException::class);

    expect(fn () => jalankan(SimpanNilai::class, admin(), ['mapel_kelas_id' => $k['mk']->id, 'semester' => 1, 'entri' => [
        ['santri_id' => $k['santri'][0]->id, 'komponen_nilai_id' => $k['komponen']['pts'], 'angka' => 101],
    ]]))->toThrow(ValidationException::class);
});

it('hanya ustadz pengampu (atau staf kurikulum) yang boleh mengisi nilai mapel-kelas', function () {
    $k = kelasNilai(1);
    $lain = ustadzUji($k['unit'], 'Ustadz Lain');
    $input = ['mapel_kelas_id' => $k['mk']->id, 'semester' => 1, 'entri' => entriNilai($k['santri'], $k['komponen'], [80])];

    expect(fn () => jalankan(SimpanNilai::class, $lain->user, $input))->toThrow(AuthorizationException::class);

    $hasil = jalankan(SimpanNilai::class, $k['ustadz']->user, $input);
    expect($hasil->isOk())->toBeTrue()->and($hasil->data['berubah'])->toBe(5);

    $kurikulum = pengguna('wakil_kurikulum', [$k['unit']]);
    expect(jalankan(SimpanNilai::class, $kurikulum, [...$input, 'entri' => [['santri_id' => $k['santri'][0]->id, 'komponen_nilai_id' => $k['komponen']['pts'], 'angka' => 60]]])->isOk())->toBeTrue();
});

it('mengaudit hanya sel yang berubah dan tidak menulis audit bila tidak ada perubahan', function () {
    $k = kelasNilai(2);
    $input = ['mapel_kelas_id' => $k['mk']->id, 'semester' => 1, 'entri' => entriNilai($k['santri'], $k['komponen'], [80, 90])];

    jalankan(SimpanNilai::class, $k['ustadz']->user, $input);
    $audit = AuditLog::query()->where('action', 'akademik.nilai.simpan_nilai')->latest('id')->first();
    expect($audit->after['sel'])->toHaveCount(10);

    $ulang = jalankan(SimpanNilai::class, $k['ustadz']->user, $input);
    expect($ulang->changedNothing())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'akademik.nilai.simpan_nilai')->count())->toBe(1);
});

it('memfinalkan hanya bila lengkap, lalu mengunci nilai dan menyimpan snapshot bobot & KKM', function () {
    $k = kelasNilai(2);
    $c = $k['komponen'];
    jalankan(SimpanNilai::class, $k['ustadz']->user, ['mapel_kelas_id' => $k['mk']->id, 'semester' => 1, 'entri' => entriNilai([$k['santri'][0]], $c, [80])]);

    expect(fn () => jalankan(FinalkanNilai::class, $k['ustadz']->user, ['mapel_kelas_id' => $k['mk']->id, 'semester' => 1]))
        ->toThrow(ValidationException::class, 'belum lengkap');

    jalankan(SimpanNilai::class, $k['ustadz']->user, ['mapel_kelas_id' => $k['mk']->id, 'semester' => 1, 'entri' => entriNilai([$k['santri'][1]], $c, [60])]);
    $hasil = jalankan(FinalkanNilai::class, $k['ustadz']->user, ['mapel_kelas_id' => $k['mk']->id, 'semester' => 1]);

    $penilaian = Penilaian::query()->firstOrFail();
    expect($hasil->data['tuntas'])->toBe(1)
        ->and($penilaian->status)->toBe(StatusPenilaian::Final)
        ->and($penilaian->kkm)->toBe(70)
        ->and(array_sum($penilaian->bobot))->toBe(100)
        ->and(Nilai::query()->where('dikunci', false)->count())->toBe(0);

    // Mengubah bobot komponen tidak mengubah nilai final (snapshot).
    jalankan(UbahKomponenNilai::class, admin(), ['komponen_nilai_id' => $c['pas'], 'bobot' => 90]);
    expect(app(LembarNilai::class)->untuk($k['mk'], Semester::Ganjil)['baris'][0]['akhir'])->toBe(80.0);

    // Terkunci: simpan ditolak.
    expect(fn () => jalankan(SimpanNilai::class, $k['ustadz']->user, ['mapel_kelas_id' => $k['mk']->id, 'semester' => 1, 'entri' => [
        ['santri_id' => $k['santri'][0]->id, 'komponen_nilai_id' => $c['pts'], 'angka' => 100],
    ]]))->toThrow(ValidationException::class, 'final');
});

it('membuka kunci nilai hanya dengan izin & alasan; agent tidak bisa langsung (R2 butuh persetujuan)', function () {
    $k = kelasNilai(1);
    jalankan(SimpanNilai::class, admin(), ['mapel_kelas_id' => $k['mk']->id, 'semester' => 1, 'entri' => entriNilai($k['santri'], $k['komponen'], [85])]);
    jalankan(FinalkanNilai::class, admin(), ['mapel_kelas_id' => $k['mk']->id, 'semester' => 1]);

    expect(fn () => jalankan(BukaKunciNilai::class, $k['ustadz']->user, ['mapel_kelas_id' => $k['mk']->id, 'semester' => 1, 'alasan' => 'Salah input nilai PTS']))
        ->toThrow(AuthorizationException::class);

    $agen = jalankan(BukaKunciNilai::class, agentActor(Risk::R1), ['mapel_kelas_id' => $k['mk']->id, 'semester' => 1, 'alasan' => 'Salah input nilai PTS']);
    expect($agen->status)->toBe(ResultStatus::Rejected)->and($agen->message)->toContain('persetujuan')
        ->and(Penilaian::query()->firstOrFail()->status)->toBe(StatusPenilaian::Final);

    $kurikulum = pengguna('wakil_kurikulum', [$k['unit']]);
    jalankan(BukaKunciNilai::class, $kurikulum, ['mapel_kelas_id' => $k['mk']->id, 'semester' => 1, 'alasan' => 'Salah input nilai PTS']);

    expect(Penilaian::query()->firstOrFail()->status)->toBe(StatusPenilaian::Draft)
        ->and(Nilai::query()->where('dikunci', true)->count())->toBe(0);
});

it('mencatat remedial dengan nilai akhir maks(awal, min(remedial, KKM))', function () {
    $k = kelasNilai(2);
    jalankan(SimpanNilai::class, admin(), ['mapel_kelas_id' => $k['mk']->id, 'semester' => 1, 'entri' => entriNilai($k['santri'], $k['komponen'], [55, 90])]);

    $hasil = jalankan(CatatRemedial::class, $k['ustadz']->user, [
        'mapel_kelas_id' => $k['mk']->id, 'semester' => 1, 'santri_id' => $k['santri'][0]->id, 'nilai_remedial' => 95, 'tanggal' => '2026-12-14',
    ]);
    expect($hasil->data['nilai_akhir'])->toBe(70.0)->and($hasil->data['tuntas'])->toBeTrue();

    $baris = app(LembarNilai::class)->untuk($k['mk'], Semester::Ganjil)['baris'];
    expect($baris[0]['rapor'])->toBe(70.0)->and($baris[0]['tuntas'])->toBeTrue();

    // Santri yang sudah tuntas tidak perlu remedial.
    expect(fn () => jalankan(CatatRemedial::class, $k['ustadz']->user, [
        'mapel_kelas_id' => $k['mk']->id, 'semester' => 1, 'santri_id' => $k['santri'][1]->id, 'nilai_remedial' => 95, 'tanggal' => '2026-12-14',
    ]))->toThrow(ValidationException::class, 'tuntas');
});

it('menolak hapus komponen yang sudah berisi nilai dan menolak agent menghapus (R3)', function () {
    $k = kelasNilai(1);
    jalankan(SimpanNilai::class, admin(), ['mapel_kelas_id' => $k['mk']->id, 'semester' => 1, 'entri' => entriNilai($k['santri'], $k['komponen'], [80])]);

    expect(fn () => jalankan(HapusKomponenNilai::class, admin(), ['komponen_nilai_id' => $k['komponen']['pts']]))
        ->toThrow(ValidationException::class);
    expect(jalankan(HapusKomponenNilai::class, agentActor(Risk::R2), ['komponen_nilai_id' => $k['komponen']['praktik']])->status)
        ->toBe(ResultStatus::Rejected);
    expect(jalankan(HapusKomponenNilai::class, admin(), ['komponen_nilai_id' => $k['komponen']['praktik']])->isOk())->toBeTrue()
        ->and(KomponenNilai::withTrashed()->find($k['komponen']['praktik'])->trashed())->toBeTrue();
});

it('dry run simpan nilai tidak menulis apa pun', function () {
    $k = kelasNilai(1);
    $hasil = jalankan(SimpanNilai::class, Actor::system(), ['mapel_kelas_id' => $k['mk']->id, 'semester' => 1, 'entri' => entriNilai($k['santri'], $k['komponen'], [80])], dryRun: true);

    expect($hasil->dryRun)->toBeTrue()->and(Nilai::query()->count())->toBe(0);
});
