<?php

use App\Actions\Akademik\AturPengampu;
use App\Actions\Akademik\BuatJadwal;
use App\Actions\Akademik\BuatKelas;
use App\Actions\Akademik\BuatMapel;
use App\Actions\Akademik\UbahKelas;
use App\Actions\Akademik\UbahMapel;
use App\Enums\ProgramTmi;
use App\Enums\RumpunMapel;
use App\Enums\TipeRombel;
use App\Models\Jadwal;
use App\Models\Kelas;
use App\Models\Mapel;
use App\Models\MapelKelas;
use Illuminate\Validation\ValidationException;

/* Tahap 12B (d): rombel pondok hanya mapel kepesantrenan; rombel formal hanya umum, kejuruan, dan P5. */

it('menolak rumpun yang salah pada kedua tipe rombel dan menerima yang benar', function (RumpunMapel $rumpun, string $rombel, bool $boleh) {
    $d = duaJalurUji();
    $kelas = $d[$rombel];
    $mapel = mapelRumpun($kelas->unit, $rumpun, 'UJI');
    $atur = fn () => jalankan(AturPengampu::class, admin(), ['kelas_id' => $kelas->id, 'mapel_id' => $mapel->id, 'jam_per_minggu' => 2]);

    if ($boleh) {
        expect($atur()->isOk())->toBeTrue();
    } else {
        expect($atur)->toThrow(ValidationException::class, 'Pilih rombel');
        expect(MapelKelas::query()->count())->toBe(0);
    }
})->with([
    'kepesantrenan di pondok' => [RumpunMapel::KepesantrenanTmi, 'biasa', true],
    'kepesantrenan di intensif' => [RumpunMapel::KepesantrenanTmi, 'intensif', true],
    'kepesantrenan di formal' => [RumpunMapel::KepesantrenanTmi, 'formal', false],
    'umum di pondok' => [RumpunMapel::UmumTerintegrasi, 'biasa', false],
    'umum di formal' => [RumpunMapel::UmumTerintegrasi, 'formal', true],
    'kejuruan di pondok' => [RumpunMapel::KejuruanFormal, 'intensif', false],
    'kejuruan di formal' => [RumpunMapel::KejuruanFormal, 'formal', true],
]);

it('menerima kokurikuler P5 di rombel formal dan menolaknya sebagai mapel kepesantrenan', function () {
    $d = duaJalurUji();
    $p5 = mapelRumpun($d['smk'], RumpunMapel::UmumTerintegrasi, 'P5', ['is_kokurikuler' => true]);

    expect(jalankan(AturPengampu::class, admin(), ['kelas_id' => $d['formal']->id, 'mapel_id' => $p5->id, 'jam_per_minggu' => 2])->isOk())->toBeTrue()
        ->and(fn () => jalankan(BuatMapel::class, admin(), [
            'unit_id' => $d['tmi']->id, 'kode' => 'P5T', 'nama' => 'P5 Pondok', 'kelompok' => 'diniyah', 'rumpun' => 'kepesantrenan_tmi', 'is_kokurikuler' => true, 'kkm' => 70, 'bahasa_pengantar' => 'indonesia',
        ]))->toThrow(ValidationException::class, 'P5');
});

it('menolak slot jadwal untuk mapel_kelas lama yang rumpunnya tidak lagi murni', function () {
    $d = duaJalurUji();
    $mapel = mapelRumpun($d['tmi'], RumpunMapel::UmumTerintegrasi, 'MTK');
    $mk = MapelKelas::query()->create(['kelas_id' => $d['biasa']->id, 'mapel_id' => $mapel->id, 'jam_per_minggu' => 2]);
    $jam = jamUji($d['tmi'], 1, '07:00', '07:40');

    expect(fn () => jalankan(BuatJadwal::class, admin(), ['kelas_id' => $d['biasa']->id, 'mapel_kelas_id' => $mk->id, 'hari' => 1, 'jam_pelajaran_id' => $jam->id]))
        ->toThrow(ValidationException::class);
    expect(Jadwal::query()->count())->toBe(0);
});

it('menolak mapel yang sudah diajarkan pindah rumpun ke jalur lain', function () {
    $d = duaJalurUji();
    $mapel = mapelRumpun($d['smk'], RumpunMapel::KejuruanFormal, 'JAR');
    slotUji($d['formal'], $mapel, '07:00', '07:40');

    expect(fn () => jalankan(UbahMapel::class, admin(), [
        ...$mapel->only(['kode', 'nama', 'kkm']), 'mapel_id' => $mapel->id, 'unit_id' => $mapel->unit_id, 'kelompok' => 'kejuruan', 'bahasa_pengantar' => 'indonesia', 'rumpun' => 'kepesantrenan_tmi',
    ]))->toThrow(ValidationException::class);
    expect(Mapel::query()->find($mapel->id)->rumpun)->toBe(RumpunMapel::KejuruanFormal);
});

it('menetapkan tipe rombel dari unit, mengunci tipe kelas yang terisi, dan membatasi tingkat Intensif', function () {
    $d = duaJalurUji();
    $dasar = ['unit_id' => $d['tmi']->id, 'tahun_ajaran_id' => $d['biasa']->tahun_ajaran_id, 'kapasitas' => 30];

    $id = jalankan(BuatKelas::class, admin(), [...$dasar, 'nama' => '3 Int A', 'tingkat' => 3, 'program' => 'intensif'])->data['id'];
    expect(Kelas::query()->find($id))->tipe_rombel->toBe(TipeRombel::PondokTmi)->program->toBe(ProgramTmi::Intensif);

    expect(fn () => jalankan(BuatKelas::class, admin(), [...$dasar, 'nama' => '2 Int A', 'tingkat' => 2, 'program' => 'intensif']))->toThrow(ValidationException::class, 'Intensif');

    santriUji($d['tmi'], $d['biasa']);
    expect(fn () => jalankan(UbahKelas::class, admin(), [...$dasar, 'kelas_id' => $d['biasa']->id, 'nama' => '4 TMI A', 'tingkat' => 4, 'tipe_rombel' => 'formal']))
        ->toThrow(ValidationException::class, 'Jalur rombel');
});
