<?php

use App\Actions\Akademik\Nilai\FinalkanNilai;
use App\Actions\Akademik\Nilai\SimpanNilai;
use App\Actions\Akademik\Tugas\BuatTugas;
use App\Actions\Akademik\Tugas\KirimNilaiTugas;
use App\Actions\Akademik\Tugas\NilaiTugas;
use App\Models\AuditLog;
use App\Models\Nilai;
use App\Models\TugasKumpul;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

beforeEach(fn () => hariUji());

it('pengampu membuat tugas, menilai pengumpulan, lalu mengirim rata-rata ke komponen nilai', function () {
    $k = kelasNilai(3);
    $u = $k['ustadz']->user;
    [$a, $b, $c] = $k['santri'];
    $komp = $k['komponen']['tugas'];

    $t1 = jalankan(BuatTugas::class, $u, ['mapel_kelas_id' => $k['mk']->id, 'judul' => 'Tugas 1', 'tenggat' => now()->addDay()->toDateTimeString(), 'komponen_nilai_id' => $komp]);
    $t2 = jalankan(BuatTugas::class, $u, ['mapel_kelas_id' => $k['mk']->id, 'judul' => 'Tugas 2', 'tenggat' => now()->addDays(2)->toDateTimeString(), 'komponen_nilai_id' => $komp]);
    expect($t1->isOk())->toBeTrue()->and($t2->isOk())->toBeTrue();

    jalankan(NilaiTugas::class, $u, ['tugas_id' => $t1->data['id'], 'entri' => [
        ['santri_id' => $a->id, 'nilai' => 80, 'dikumpulkan_pada' => now()->toDateTimeString()],
        ['santri_id' => $b->id, 'nilai' => 60.5],
    ]]);
    jalankan(NilaiTugas::class, $u, ['tugas_id' => $t2->data['id'], 'entri' => [
        ['santri_id' => $a->id, 'nilai' => 90],
        ['santri_id' => $c->id, 'nilai' => 70, 'umpan_balik' => 'Rapi.'],
    ]]);

    expect(TugasKumpul::query()->count())->toBe(4);

    // Tanpa "kosong = 0": rata-rata hanya dari tugas yang dinilai.
    $kirim = jalankan(KirimNilaiTugas::class, $u, ['mapel_kelas_id' => $k['mk']->id, 'semester' => 1, 'komponen_nilai_id' => $komp]);
    expect($kirim->isOk())->toBeTrue()->and($kirim->data['terkirim'])->toBe(3);

    $angka = fn ($s) => (float) Nilai::query()->where('santri_id', $s->id)->where('komponen_nilai_id', $komp)->value('angka');
    expect($angka($a))->toBe(85.0)->and($angka($b))->toBe(60.5)->and($angka($c))->toBe(70.0);

    // Dengan "kosong = 0": tugas yang tidak dikumpulkan dihitung nol.
    jalankan(KirimNilaiTugas::class, $u, ['mapel_kelas_id' => $k['mk']->id, 'semester' => 1, 'komponen_nilai_id' => $komp, 'kosong_nol' => true]);
    expect($angka($b))->toBe(30.25)->and($angka($c))->toBe(35.0);

    expect(AuditLog::query()->where('action', app(KirimNilaiTugas::class)->key())->count())->toBe(2);
});

it('menolak nilai tugas untuk santri di luar kelas dan ustadz bukan pengampu', function () {
    $k = kelasNilai(1);
    $lain = kelasNilai(1, $k['unit'], '7B');
    $id = jalankan(BuatTugas::class, $k['ustadz']->user, ['mapel_kelas_id' => $k['mk']->id, 'judul' => 'T', 'tenggat' => now()->addDay()->toDateTimeString()])->data['id'];

    expect(fn () => jalankan(NilaiTugas::class, $k['ustadz']->user, ['tugas_id' => $id, 'entri' => [['santri_id' => $lain['santri'][0]->id, 'nilai' => 90]]]))
        ->toThrow(ValidationException::class, 'bukan anggota kelas');

    expect(fn () => jalankan(NilaiTugas::class, $lain['ustadz']->user, ['tugas_id' => $id, 'entri' => [['santri_id' => $k['santri'][0]->id, 'nilai' => 90]]]))
        ->toThrow(AuthorizationException::class);
    expect(TugasKumpul::query()->count())->toBe(0);
});

it('tidak bisa mengirim nilai tugas ke komponen yang sudah final', function () {
    $k = kelasNilai(1);
    $u = $k['ustadz']->user;
    $komp = $k['komponen']['tugas'];
    $id = jalankan(BuatTugas::class, $u, ['mapel_kelas_id' => $k['mk']->id, 'judul' => 'T', 'tenggat' => now()->addDay()->toDateTimeString(), 'komponen_nilai_id' => $komp])->data['id'];
    jalankan(NilaiTugas::class, $u, ['tugas_id' => $id, 'entri' => [['santri_id' => $k['santri'][0]->id, 'nilai' => 88]]]);
    jalankan(SimpanNilai::class, admin(), ['mapel_kelas_id' => $k['mk']->id, 'semester' => 1, 'entri' => entriNilai($k['santri'], $k['komponen'], [75])]);
    jalankan(FinalkanNilai::class, admin(), ['mapel_kelas_id' => $k['mk']->id, 'semester' => 1]);

    expect(fn () => jalankan(KirimNilaiTugas::class, $u, ['mapel_kelas_id' => $k['mk']->id, 'semester' => 1, 'komponen_nilai_id' => $komp]))
        ->toThrow(ValidationException::class);
    expect((float) Nilai::query()->where('komponen_nilai_id', $komp)->value('angka'))->toBe(75.0);
});
