<?php

use App\Actions\Akademik\BuatJadwal;
use App\Actions\Kurikulum\AturPemetaanSilabus;
use App\Actions\Kurikulum\SimpanSilabus;
use App\Enums\JalurKurikulum;
use App\Enums\ProgramTmi;
use App\Enums\RumpunMapel;
use App\Enums\Semester;
use App\Filament\Pages\SilabusTingkat;
use App\Filament\Resources\Silabus\Pages\EditSilabus;
use App\Models\AuditLog;
use App\Models\BidangStudi;
use App\Models\Mapel;
use App\Models\MapelKelas;
use App\Models\Silabus;
use App\Models\SilabusButir;
use App\Models\SilabusPemetaan;
use App\Queries\Kurikulum\PetaSilabus;
use Database\Seeders\KurikulumTmiSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/* Tahap 12B, D-140: silabus dari dokumen, pemetaan kelas intensif, dan pengelolaannya. */

function materi(string $kode, int $tingkat, int $semester, JalurKurikulum $jalur = JalurKurikulum::Intensif): array
{
    $mapel = Mapel::query()->withoutGlobalScopes()->where('kode', $kode)->firstOrFail();

    return app(PetaSilabus::class)->untuk($mapel->id, '2026/2027', $jalur, $tingkat, Semester::from($semester))['butir']->pluck('materi')->all();
}

function seedKurikulum(): void
{
    foreach (['TMI' => 'tmi', 'SMP' => 'smp', 'SMA' => 'sma', 'SMK' => 'smk'] as $kode => $jenjang) {
        taAktif(unit($kode, $jenjang));
    }

    test()->seed(KurikulumTmiSeeder::class);
}

it('mengisi silabus dan memetakan kelas intensif sesuai dokumen', function () {
    seedKurikulum();

    expect(BidangStudi::query()->whereNotNull('sks_biasa')->count())->toBe(8)
        ->and(Mapel::query()->withoutGlobalScopes()->where('rumpun', RumpunMapel::KepesantrenanTmi->value)->count())->toBe(29);

    $biasa = JalurKurikulum::Biasa;

    // 6 Int: Sem 1 = seluruh Kelas V, Sem 2 = seluruh Kelas VI.
    expect(materi('NHW', 6, 1))->toBe([...materi('NHW', 5, 1, $biasa), ...materi('NHW', 5, 2, $biasa)])
        ->and(materi('NHW', 6, 2))->toBe([...materi('NHW', 6, 1, $biasa), ...materi('NHW', 6, 2, $biasa)])
        // 1 Int = Kelas I–II, 3 Int = Kelas III–IV pada semester yang sama.
        ->and(materi('MTL', 1, 1))->toBe([...materi('MTL', 1, 1, $biasa), ...materi('MTL', 2, 1, $biasa)])
        ->and(materi('MTL', 3, 2))->toBe([...materi('MTL', 3, 2, $biasa), ...materi('MTL', 4, 2, $biasa)])
        // Tanpa baris Kelas VI: Al-Insya' Sem 2 dan Al-Hadist Sem 1–2 tetap terisi.
        ->and(materi('INS', 6, 2))->toBe([...materi('INS', 5, 1, $biasa), ...materi('INS', 5, 2, $biasa)])->not->toBeEmpty()
        ->and(materi('HDS', 6, 1))->toBe(materi('HDS', 5, 1, $biasa))->not->toBeEmpty()
        ->and(materi('HDS', 6, 2))->toBe(materi('HDS', 5, 2, $biasa))->not->toBeEmpty()
        // Mantiq hanya Sem 2, Muqoronatul Adyan hanya Sem 1.
        ->and(materi('MTQ', 6, 1))->toBe([])->and(materi('MTQ', 6, 2))->not->toBeEmpty()
        ->and(materi('ADY', 6, 1))->not->toBeEmpty()->and(materi('ADY', 6, 2))->toBe([])
        // Al-Faroidh 3 Int punya silabus padat sendiri dan tuntas di Ganjil; Al-Tauhid dipadatkan di Genap.
        ->and(materi('FRD', 3, 1))->toContain("Masa'il Masyhurah")->and(materi('FRD', 3, 2))->toBe([])
        ->and(materi('THD', 3, 2))->toBe(materi('THD', 4, 2, $biasa))->not->toBeEmpty()
        ->and(SilabusPemetaan::query()->where('tingkat', 3)->where('semester', 2)->whereIn('mapel_id', Mapel::query()->withoutGlobalScopes()->where('kode', 'THD')->select('id'))->value('catatan'))->toContain('dipadatkan')
        // CP formal satu fase berlaku di setiap semester.
        ->and(materi('KTKJ', 11, 1, JalurKurikulum::Formal))->toBe(materi('KTKJ', 12, 2, JalurKurikulum::Formal))->not->toBeEmpty()
        ->and(Mapel::query()->withoutGlobalScopes()->where('kode', 'P5')->where('is_kokurikuler', true)->count())->toBe(3);

    // Menjalankan ulang tidak menggandakan apa pun.
    $jumlah = [Silabus::query()->count(), SilabusButir::query()->count(), SilabusPemetaan::query()->count(), Mapel::query()->count()];
    test()->seed(KurikulumTmiSeeder::class);
    expect([Silabus::query()->count(), SilabusButir::query()->count(), SilabusPemetaan::query()->count(), Mapel::query()->count()])->toBe($jumlah);

    // Dictation 0 SKS tidak dapat dijadwalkan sendiri.
    $dct = Mapel::query()->withoutGlobalScopes()->where('kode', 'DCT')->firstOrFail();
    $kelas = kelasUji($dct->unit, nama: '1 Int A', tingkat: 1, attrs: ['program' => ProgramTmi::Intensif]);
    $mk = MapelKelas::query()->create(['kelas_id' => $kelas->id, 'mapel_id' => $dct->id, 'jam_per_minggu' => 1]);
    expect($dct->bobot_sks)->toBe(0)
        ->and(fn () => jalankan(BuatJadwal::class, admin(), ['kelas_id' => $kelas->id, 'mapel_kelas_id' => $mk->id, 'hari' => 1, 'jam_pelajaran_id' => jamUji($dct->unit, 1, '07:00', '07:40')->id]))
        ->toThrow(ValidationException::class);

    // Halaman Silabus: 6 Int Sem 1 menampilkan Kelas V, Sem 2 menampilkan Kelas VI, teks Arab RTL.
    masukSebagai(admin());
    $nhw = Mapel::query()->withoutGlobalScopes()->where('kode', 'NHW')->firstOrFail();
    Livewire::test(SilabusTingkat::class, ['jalur' => 'intensif', 'tingkat' => 6, 'mapel' => $nhw->id])
        ->set(['jalur' => 'intensif'])->set('tingkat', 6)->set('mapel', $nhw->id)
        ->assertSee('Memakai materi Kelas V')->assertDontSee('Memakai materi Kelas VI')
        ->assertSeeHtml('dir="rtl" lang="ar"')
        ->call('pilihSemester', 2)
        ->assertSee('Memakai materi Kelas VI')
        ->set('mapel', null)->assertSee('Mantiq');
});

it('menyimpan silabus beserta butirnya, menolak jalur yang salah, dan mencatat audit', function () {
    $d = duaJalurUji();
    $pondok = mapelRumpun($d['tmi'], RumpunMapel::KepesantrenanTmi, 'NHW');
    $dasar = ['mapel_id' => $pondok->id, 'tahun_ajaran' => '2026/2027', 'jalur' => 'biasa', 'tingkat' => 5];

    $id = jalankan(SimpanSilabus::class, admin(), [...$dasar, 'kitab_pegangan' => 'النحو الواضح', 'butir' => [
        ['semester' => 1, 'materi' => 'المبتدأ والخبر'], ['semester' => 1, 'cabang_ilmu' => 'Ilmu Bayan', 'materi' => 'التشبيه'], ['semester' => 2, 'materi' => 'الحال'],
    ]])->data['id'];
    $silabus = Silabus::query()->findOrFail($id);
    $butir = $silabus->butir;

    expect($butir->pluck('urutan')->all())->toBe([1, 2, 1])->and($butir[1]->cabang_ilmu)->toBe('Ilmu Bayan');

    // Butir yang tidak dikirim dihapus lunak; yang ber-id tetap barisnya.
    jalankan(SimpanSilabus::class, admin(), [...$dasar, 'butir' => [['id' => $butir[2]->id, 'semester' => 2, 'materi' => 'الحال والتمييز']]]);
    expect($silabus->butir()->pluck('id')->all())->toBe([$butir[2]->id])
        ->and(SilabusButir::withTrashed()->where('silabus_id', $id)->count())->toBe(3)
        ->and($silabus->refresh()->kitab_pegangan)->toBe('النحو الواضح')
        ->and(AuditLog::query()->where('subject_type', $silabus->getMorphClass())->where('subject_id', $id)->count())->toBe(2);

    expect(fn () => jalankan(SimpanSilabus::class, admin(), [...$dasar, 'jalur' => 'formal', 'tingkat' => 10]))->toThrow(ValidationException::class)
        ->and(fn () => jalankan(SimpanSilabus::class, admin(), [...$dasar, 'jalur' => 'intensif', 'tingkat' => 2]))->toThrow(ValidationException::class)
        ->and(fn () => jalankan(SimpanSilabus::class, ustadzUji($d['tmi'])->user, $dasar))->toThrow(AuthorizationException::class)
        ->and(fn () => jalankan(SimpanSilabus::class, pengguna('wakil_kurikulum', [$d['smk']]), $dasar))->toThrow(AuthorizationException::class);
});

it('mengubah pemetaan intensif dan menolak silabus mapel lain', function () {
    $d = duaJalurUji();
    [$a, $b] = [mapelRumpun($d['tmi'], RumpunMapel::KepesantrenanTmi, 'NHW'), mapelRumpun($d['tmi'], RumpunMapel::KepesantrenanTmi, 'SHF')];
    $ids = [];

    foreach ([[$a, 5], [$a, 6], [$b, 5]] as [$m, $t]) {
        $ids[] = jalankan(SimpanSilabus::class, admin(), ['mapel_id' => $m->id, 'tahun_ajaran' => '2026/2027', 'jalur' => 'biasa', 'tingkat' => $t,
            'butir' => [['semester' => 1, 'materi' => "S1-{$t}"], ['semester' => 2, 'materi' => "S2-{$t}"]]])->data['id'];
    }

    $kunci = ['mapel_id' => $a->id, 'tahun_ajaran' => '2026/2027', 'tingkat' => 6, 'semester' => 1];
    jalankan(AturPemetaanSilabus::class, admin(), [...$kunci, 'sumber' => [['silabus_id' => $ids[0]], ['silabus_id' => $ids[1], 'semester_sumber' => 2]]]);

    expect(materi('NHW', 6, 1))->toBe(['S1-5', 'S2-5', 'S2-6'])
        ->and(fn () => jalankan(AturPemetaanSilabus::class, admin(), [...$kunci, 'sumber' => [['silabus_id' => $ids[2]]]]))->toThrow(ValidationException::class);
});

it('mengubah silabus dari form Filament per semester', function () {
    $d = duaJalurUji();
    $mapel = mapelRumpun($d['tmi'], RumpunMapel::KepesantrenanTmi, 'NHW');
    $id = jalankan(SimpanSilabus::class, admin(), ['mapel_id' => $mapel->id, 'tahun_ajaran' => '2026/2027', 'jalur' => 'biasa', 'tingkat' => 5, 'butir' => [['semester' => 2, 'materi' => 'الحال']]])->data['id'];
    masukSebagai(admin());

    Livewire::test(EditSilabus::class, ['record' => $id])
        ->assertFormSet(['kitab_pegangan' => null])
        ->fillForm(['kitab_pegangan' => 'Jurumiyah', 'butir_1' => [['materi' => 'المبتدأ']]])
        ->call('save')->assertHasNoFormErrors();

    $silabus = Silabus::query()->findOrFail($id);
    expect($silabus->kitab_pegangan)->toBe('Jurumiyah')->and($silabus->butir->pluck('materi', 'semester')->all())->toBe([1 => 'المبتدأ', 2 => 'الحال']);
});
