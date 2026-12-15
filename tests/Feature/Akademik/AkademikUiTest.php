<?php

use App\Actions\Akademik\Nilai\FinalkanNilai;
use App\Actions\Akademik\Nilai\SimpanNilai;
use App\Actions\Akademik\Rapor\CatatUnduhAkademik;
use App\Actions\Akademik\Ujian\BuatSoal;
use App\Actions\Akademik\Ujian\BuatUjian;
use App\Actions\Akademik\Ujian\TerbitkanUjian;
use App\Enums\StatusRapor;
use App\Filament\Pages\InputNilai;
use App\Filament\Pages\KetuntasanRemedial;
use App\Filament\Pages\RaporKelas;
use App\Filament\Resources\Soal\Pages\CreateSoal;
use App\Filament\Resources\Ujian\Pages\AwasiUjian;
use App\Jobs\CetakRaporKelasJob;
use App\Models\AuditLog;
use App\Models\Nilai;
use App\Models\Rapor;
use App\Models\Soal;
use App\Models\Ujian;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(fn () => hariUji());

const HALAMAN_AKADEMIK = [
    'nilai' => '/admin/input-nilai',
    'remedial' => '/admin/ketuntasan-remedial',
    'rapor' => '/admin/rapor-kelas',
    'komponen' => '/admin/komponen-nilai',
    'soal' => '/admin/bank-soal',
    'soal.tambah' => '/admin/bank-soal/tambah',
    'ujian' => '/admin/ujian',
    'ujian.tambah' => '/admin/ujian/tambah',
    'tugas' => '/admin/tugas',
    'skl' => '/admin/skl',
];

dataset('peran_akademik', [
    'admin_unit' => ['admin_unit', ['nilai', 'remedial', 'rapor', 'komponen', 'soal', 'ujian', 'tugas', 'skl']],
    'wakil_kurikulum' => ['wakil_kurikulum', array_keys(HALAMAN_AKADEMIK)],
    'ustadz' => ['ustadz', ['nilai', 'remedial', 'soal', 'soal.tambah', 'ujian', 'ujian.tambah', 'tugas']],
    'wali_kelas' => ['wali_kelas', ['nilai', 'remedial', 'rapor', 'soal', 'soal.tambah', 'ujian', 'ujian.tambah', 'tugas']],
    'mudir' => ['mudir', ['nilai', 'remedial', 'rapor', 'komponen', 'soal', 'ujian', 'tugas', 'skl']],
    'santri' => ['santri', []],
]);

it('membuka hanya halaman akademik yang diizinkan untuk peran', function (string $peran, array $boleh) {
    $this->actingAs(pengguna($peran, [unit()], ['app_authentication_secret' => 'JBSWY3DPEHPK3PXP']));

    foreach (HALAMAN_AKADEMIK as $kunci => $url) {
        $harapan = in_array($kunci, $boleh, true) ? 200 : 403;
        expect($this->get($url)->status())->toBe($harapan, "Peran {$peran} membuka {$url}");
    }
})->with('peran_akademik');

it('grid nilai: pengampu menyimpan sel tanpa render ulang dan mendapat hasil hitung ulang', function () {
    $k = kelasNilai(2);
    masukSebagai($k['ustadz']->user);
    [$a, $b] = $k['santri'];

    $layar = Livewire::test(InputNilai::class, ['mapelKelasId' => $k['mk']->id])
        ->assertSee($a->nama)
        ->assertSee('KKM/KKTP')
        ->assertSee('Simpan semua');

    $entri = [];
    foreach ($k['komponen'] as $kode => $id) {
        if ($kode !== 'praktik') {
            $entri[] = ['santri_id' => $a->id, 'komponen_nilai_id' => $id, 'angka' => '85,5'];
        }
    }

    $hasil = $layar->instance()->simpan($entri);

    expect($hasil['ok'])->toBeTrue()
        ->and($hasil['baris'][$a->id]['status'])->toBe('tuntas')
        ->and($hasil['baris'][$a->id]['akhir'])->toBe('85,50')
        ->and($hasil['baris'][$b->id]['status'])->toBe('kosong')
        ->and((float) Nilai::query()->where('santri_id', $a->id)->value('angka'))->toBe(85.5);

    // Isian tidak valid dipetakan ke sel; tidak ada yang tersimpan.
    $salah = $layar->instance()->simpan([['santri_id' => $b->id, 'komponen_nilai_id' => $k['komponen']['harian'], 'angka' => '120']]);
    expect($salah['ok'])->toBeFalse()
        ->and($salah['galat'])->toHaveKey($b->id.':'.$k['komponen']['harian'])
        ->and(Nilai::query()->where('santri_id', $b->id)->exists())->toBeFalse();
});

it('grid nilai: ustadz bukan pengampu tidak melihat mapel dan tidak bisa menulis', function () {
    $k = kelasNilai(1);
    $lain = ustadzUji($k['unit'], 'Ustadz Lain');
    masukSebagai($lain->user);

    $layar = Livewire::test(InputNilai::class, ['mapelKelasId' => $k['mk']->id])
        ->assertSee('belum menjadi pengampu');

    $hasil = $layar->instance()->simpan([['santri_id' => $k['santri'][0]->id, 'komponen_nilai_id' => $k['komponen']['harian'], 'angka' => '90']]);
    expect($hasil['ok'])->toBeFalse()->and(Nilai::query()->count())->toBe(0);
});

it('grid nilai: finalkan dari tombol halaman lalu sel menjadi hanya-baca', function () {
    $k = kelasNilai(2);
    masukSebagai($k['ustadz']->user);
    jalankan(SimpanNilai::class, $k['ustadz']->user, ['mapel_kelas_id' => $k['mk']->id, 'semester' => 1, 'entri' => entriNilai($k['santri'], $k['komponen'], [80, 60])]);

    Livewire::test(InputNilai::class, ['mapelKelasId' => $k['mk']->id])
        ->callAction('finalkan')
        ->assertNotified()
        ->assertSee('Final — nilai terkunci')
        ->assertSee('readonly', escape: false)
        ->assertActionHidden('finalkan');

    Livewire::test(KetuntasanRemedial::class, ['mapelKelasId' => $k['mk']->id])
        ->assertSee($k['santri'][1]->nama)
        ->assertSee('Belum tuntas')
        ->set('isian.'.$k['santri'][1]->id, '75')
        ->call('catat', $k['santri'][1]->id)
        ->assertSee('70,00');
});

it('rapor kelas: wali kelas mengisi catatan lewat modal, finalkan, lalu cetak masuk antrean', function () {
    Queue::fake();
    $k = kelasNilai(2);
    $k['kelas']->update(['wali_kelas_id' => $k['ustadz']->id]);
    $wali = $k['ustadz']->user->assignRole('wali_kelas');
    jalankan(SimpanNilai::class, admin(), ['mapel_kelas_id' => $k['mk']->id, 'semester' => 1, 'entri' => entriNilai($k['santri'], $k['komponen'], [80, 90])]);
    jalankan(FinalkanNilai::class, admin(), ['mapel_kelas_id' => $k['mk']->id, 'semester' => 1]);
    masukSebagai($wali);

    Livewire::test(RaporKelas::class, ['kelasId' => $k['kelas']->id])
        ->assertSee($k['santri'][0]->nama)
        ->callAction('catatan', ['predikat_sikap' => 'baik', 'sikap' => 'Santun', 'catatan_wali_kelas' => 'Pertahankan.'], ['santri' => $k['santri'][0]->id, 'nama' => 'x'])
        ->assertHasNoActionErrors()
        ->callAction('finalkan')
        ->assertSee('Final')
        ->callAction('cetak');

    expect(Rapor::query()->where('santri_id', $k['santri'][0]->id)->value('catatan_wali_kelas'))->toBe('Pertahankan.')
        ->and(Rapor::query()->where('status', StatusRapor::Final->value)->count())->toBe(2);
    Queue::assertPushed(CetakRaporKelasJob::class);
});

it('unduh legger & pratinjau rapor tercatat di audit; ustadz lain ditolak', function () {
    $k = kelasNilai(2);
    $k['kelas']->update(['wali_kelas_id' => $k['ustadz']->id]);
    $wali = masukSebagai($k['ustadz']->user->assignRole('wali_kelas'));

    $this->get(route('filament.admin.akademik.legger', ['kelas' => $k['kelas']->id, 'semester' => 1, 'format' => 'xlsx']))->assertOk()->assertDownload();
    $this->get(route('filament.admin.akademik.rapor', ['kelas' => $k['kelas']->id, 'semester' => 1]))->assertOk()->assertHeader('Content-Type', 'application/pdf');

    expect(AuditLog::query()->where('action', app(CatatUnduhAkademik::class)->key())->where('user_id', $wali->id)->count())->toBe(2);

    $lain = ustadzUji($k['unit'], 'Ustadz Lain');
    masukSebagai($lain->user->assignRole('wali_kelas'));
    $this->get(route('filament.admin.akademik.legger', ['kelas' => $k['kelas']->id, 'semester' => 1, 'format' => 'pdf']))->assertForbidden();
});

it('bank soal: membuat soal PG berteks Arab lewat form dengan pratinjau RTL', function () {
    $k = kelasNilai(1);
    masukSebagai($k['ustadz']->user);

    Livewire::test(CreateSoal::class)
        ->fillForm([
            'mapel_id' => $k['mk']->mapel_id,
            'jenis' => 'pg',
            'pertanyaan' => 'ما هو الفعل؟ $x^2$',
            'opsi' => [
                ['teks' => 'ذهب', 'is_benar' => true],
                ['teks' => 'بيت', 'is_benar' => false],
            ],
        ])
        ->assertSee('dir="rtl"', escape: false)
        ->assertSee('<math', escape: false)
        ->call('create')
        ->assertHasNoFormErrors();

    $soal = Soal::query()->with('opsi')->firstOrFail();
    expect($soal->opsi)->toHaveCount(2)->and($soal->opsi->firstWhere('is_benar', true)?->teks)->toBe('ذهب');
});

it('pengawasan ujian menampilkan token dan status peserta', function () {
    $k = kelasNilai(2);
    $u = masukSebagai($k['ustadz']->user);
    $soal = jalankan(BuatSoal::class, $u, ['mapel_id' => $k['mk']->mapel_id, 'jenis' => 'esai', 'pertanyaan' => 'Jelaskan.'])->data['id'];
    $id = jalankan(BuatUjian::class, $u, ['mapel_id' => $k['mk']->mapel_id, 'judul' => 'Kuis 1', 'jenis' => 'kuis', 'mode' => 'cbt', 'durasi_menit' => 30,
        'kelas_ids' => [$k['kelas']->id], 'soal' => [['soal_id' => $soal, 'bobot' => 1]]])->data['id'];
    jalankan(TerbitkanUjian::class, $u, ['ujian_id' => $id]);
    $ujian = Ujian::query()->findOrFail($id);

    Livewire::test(AwasiUjian::class, ['record' => $id])
        ->assertSee($ujian->token)
        ->assertSee('Belum masuk')
        ->assertSee($k['santri'][0]->nama);

    $this->get(route('filament.admin.akademik.kartu-ujian', ['ujian' => $id]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
});
