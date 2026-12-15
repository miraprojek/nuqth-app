<?php

use App\Actions\Akademik\Ujian\AnalisisButirSoal;
use App\Actions\Akademik\Ujian\AturPesertaCbt;
use App\Actions\Akademik\Ujian\BuatSoal;
use App\Actions\Akademik\Ujian\BuatUjian;
use App\Actions\Akademik\Ujian\CatatKejadianCbt;
use App\Actions\Akademik\Ujian\KirimNilaiUjian;
use App\Actions\Akademik\Ujian\KoreksiJawaban;
use App\Actions\Akademik\Ujian\MasukCbt;
use App\Actions\Akademik\Ujian\SelesaikanUjian;
use App\Actions\Akademik\Ujian\SimpanJawaban;
use App\Actions\Akademik\Ujian\TerbitkanUjian;
use App\Actions\Akademik\Ujian\TutupUjian;
use App\Actions\Akademik\Ujian\UbahSoal;
use App\Agent\Actor;
use App\Agent\Channel;
use App\Enums\StatusPeserta;
use App\Livewire\Cbt\Kerjakan;
use App\Livewire\Cbt\Masuk;
use App\Livewire\Cbt\SesiCbt;
use App\Models\AuditLog;
use App\Models\Jawaban;
use App\Models\Nilai;
use App\Models\Soal;
use App\Models\Ujian;
use App\Models\UjianKejadian;
use App\Models\UjianPeserta;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(fn () => hariUji());

function tamuCbt(): Actor
{
    return new Actor(userId: null, channel: Channel::Web, ip: '10.0.0.9');
}

/**
 * Ujian CBT terbit: 1 PG, 1 PG kompleks, 1 isian (Arab), 1 esai, 1 menjodohkan.
 *
 * @return array{k: array<string, mixed>, ujian: Ujian, soal: array<string, Soal>}
 */
function ujianSiap(int $jumlahSantri = 2): array
{
    $k = kelasNilai($jumlahSantri);
    $u = $k['ustadz']->user;
    $mapelId = $k['mk']->mapel_id;

    $buat = fn (array $data): Soal => Soal::query()->findOrFail(jalankan(BuatSoal::class, $u, ['mapel_id' => $mapelId, ...$data])->data['id']);

    $soal = [
        'pg' => $buat(['jenis' => 'pg', 'pertanyaan' => 'Hukum shalat lima waktu adalah …', 'opsi' => [
            ['teks' => 'Wajib', 'is_benar' => true], ['teks' => 'Sunnah'], ['teks' => 'Makruh'], ['teks' => 'Mubah'],
        ]]),
        'kompleks' => $buat(['jenis' => 'pg_kompleks', 'pertanyaan' => 'Rukun wudhu: $a^2$', 'opsi' => [
            ['teks' => 'Niat', 'is_benar' => true], ['teks' => 'Membasuh muka', 'is_benar' => true], ['teks' => 'Bersiwak'],
        ]]),
        'isian' => $buat(['jenis' => 'isian', 'pertanyaan' => 'ما معنى "كتاب"؟', 'kunci' => ['buku']]),
        'esai' => $buat(['jenis' => 'esai', 'pertanyaan' => 'Jelaskan hikmah puasa.']),
        'jodoh' => $buat(['jenis' => 'menjodohkan', 'pertanyaan' => 'Jodohkan.', 'opsi' => [
            ['teks' => 'Subuh', 'pasangan' => '2 rakaat'], ['teks' => 'Maghrib', 'pasangan' => '3 rakaat'],
        ]]),
    ];

    $id = jalankan(BuatUjian::class, $u, [
        'mapel_id' => $mapelId, 'judul' => 'UH Fiqih 1', 'jenis' => 'uh', 'mode' => 'cbt', 'durasi_menit' => 60,
        'mulai' => '2026-12-14 07:00:00', 'selesai' => '2026-12-14 12:00:00',
        'komponen_nilai_id' => $k['komponen']['harian'], 'kelas_ids' => [$k['kelas']->id],
        'soal' => array_map(fn (Soal $s): array => ['soal_id' => $s->id, 'bobot' => 2], array_values($soal)),
    ])->data['id'];
    jalankan(TerbitkanUjian::class, $u, ['ujian_id' => $id]);

    return ['k' => $k, 'ujian' => Ujian::query()->findOrFail($id), 'soal' => $soal];
}

function masukPeserta(UjianPeserta $p, Ujian $ujian, string $sesi = 'sesi-a'): int
{
    return jalankan(MasukCbt::class, tamuCbt(), [
        'nis' => $p->santri->nis, 'kode_akses' => $p->kode_akses, 'token' => $ujian->token, 'sesi_id' => $sesi,
    ])->data['peserta_id'];
}

it('memvalidasi kunci jawaban saat membuat soal', function () {
    $k = kelasNilai(1);

    expect(fn () => jalankan(BuatSoal::class, $k['ustadz']->user, ['mapel_id' => $k['mk']->mapel_id, 'jenis' => 'pg', 'pertanyaan' => 'X', 'opsi' => [
        ['teks' => 'A', 'is_benar' => true], ['teks' => 'B', 'is_benar' => true],
    ]]))->toThrow(ValidationException::class, 'tepat 1');

    expect(fn () => jalankan(BuatSoal::class, $k['ustadz']->user, ['mapel_id' => $k['mk']->mapel_id, 'jenis' => 'isian', 'pertanyaan' => 'X']))
        ->toThrow(ValidationException::class);
});

it('menerbitkan ujian dengan token & kode akses pribadi, lalu mengunci isi soal yang sudah dipakai', function () {
    ['ujian' => $ujian, 'soal' => $soal, 'k' => $k] = ujianSiap();

    expect($ujian->token)->toHaveLength(6)
        ->and(UjianPeserta::query()->count())->toBe(2)
        ->and(UjianPeserta::query()->first()->kode_akses)->toHaveLength(6)
        ->and(UjianPeserta::query()->first()->toArray())->not->toHaveKey('kode_akses');

    expect(fn () => jalankan(UbahSoal::class, $k['ustadz']->user, ['soal_id' => $soal['pg']->id, 'mapel_id' => $k['mk']->mapel_id, 'jenis' => 'pg', 'pertanyaan' => 'Diubah', 'opsi' => [
        ['teks' => 'Wajib', 'is_benar' => true], ['teks' => 'Sunnah'],
    ]]))->toThrow(ValidationException::class, 'dipakai');
});

it('menolak masuk dengan kode salah, dan mengunci peserta ke satu perangkat', function () {
    ['ujian' => $ujian] = ujianSiap();
    $p = UjianPeserta::query()->with('santri')->firstOrFail();

    expect(fn () => jalankan(MasukCbt::class, tamuCbt(), ['nis' => $p->santri->nis, 'kode_akses' => 'SALAH1', 'token' => $ujian->token, 'sesi_id' => 'x']))
        ->toThrow(ValidationException::class, 'tidak cocok');

    masukPeserta($p, $ujian, 'sesi-a');
    $p->refresh();
    expect($p->status)->toBe(StatusPeserta::Mengerjakan)
        ->and($p->urutan_soal)->toHaveCount(5)
        ->and($p->batas_pada->toDateTimeString())->toBe('2026-12-14 09:00:00');

    expect(fn () => masukPeserta($p, $ujian, 'sesi-b'))->toThrow(ValidationException::class, 'perangkat lain');

    // Pengawas mereset login → boleh masuk dari perangkat lain.
    $pengawas = pengguna('ustadz', [$ujian->unit_id]);
    jalankan(AturPesertaCbt::class, $pengawas, ['peserta_id' => $p->id, 'aksi' => 'reset']);
    expect(masukPeserta($p, $ujian, 'sesi-b'))->toBe($p->id);
});

it('menyimpan jawaban tanpa audit per jawaban, mencatat pindah tab, jeda & lanjut mengembalikan waktu', function () {
    ['ujian' => $ujian, 'soal' => $soal] = ujianSiap();
    $p = UjianPeserta::query()->with('santri')->firstOrFail();
    $pid = masukPeserta($p, $ujian);
    $aktor = Actor::pesertaUjian($pid);
    $auditAwal = AuditLog::query()->count();

    jalankan(SimpanJawaban::class, $aktor, ['peserta_id' => $pid, 'sesi_id' => 'sesi-a', 'soal_id' => $soal['pg']->id, 'jawaban' => $soal['pg']->opsi[1]->id]);
    jalankan(SimpanJawaban::class, $aktor, ['peserta_id' => $pid, 'sesi_id' => 'sesi-a', 'soal_id' => $soal['pg']->id, 'jawaban' => $soal['pg']->opsi[0]->id, 'ragu' => true]);
    expect(Jawaban::query()->count())->toBe(1)
        ->and(Jawaban::query()->first()->ragu)->toBeTrue()
        ->and(AuditLog::query()->count())->toBe($auditAwal);

    // Peserta lain tidak bisa menulis jawaban peserta ini.
    expect(fn () => jalankan(SimpanJawaban::class, Actor::pesertaUjian($pid + 1), ['peserta_id' => $pid, 'sesi_id' => 'sesi-a', 'soal_id' => $soal['pg']->id, 'jawaban' => 1]))
        ->toThrow(AuthorizationException::class);

    jalankan(CatatKejadianCbt::class, $aktor, ['peserta_id' => $pid, 'sesi_id' => 'sesi-a', 'jenis' => 'pindah_tab', 'detik' => 12]);
    expect(UjianPeserta::query()->find($pid)->pindah_tab)->toBe(1)
        ->and(UjianKejadian::query()->where('jenis', 'pindah_tab')->value('keterangan'))->toBe('Keluar 12 detik');

    $pengawas = pengguna('ustadz', [$ujian->unit_id]);
    jalankan(AturPesertaCbt::class, $pengawas, ['peserta_id' => $pid, 'aksi' => 'jeda']);
    expect(fn () => jalankan(SimpanJawaban::class, $aktor, ['peserta_id' => $pid, 'sesi_id' => 'sesi-a', 'soal_id' => $soal['pg']->id, 'jawaban' => 1]))
        ->toThrow(ValidationException::class, 'dijeda');

    hariUji('2026-12-14 08:10:00');
    jalankan(AturPesertaCbt::class, $pengawas, ['peserta_id' => $pid, 'aksi' => 'lanjut']);
    expect(UjianPeserta::query()->find($pid)->batas_pada->toDateTimeString())->toBe('2026-12-14 09:10:00');
});

it('menilai otomatis semua jenis soal, koreksi esai, lalu mengirim nilai ke lembar nilai', function () {
    ['ujian' => $ujian, 'soal' => $soal, 'k' => $k] = ujianSiap(1);
    $p = UjianPeserta::query()->with('santri')->firstOrFail();
    $pid = masukPeserta($p, $ujian);
    $aktor = Actor::pesertaUjian($pid);
    $jawab = fn (Soal $s, mixed $j) => jalankan(SimpanJawaban::class, $aktor, ['peserta_id' => $pid, 'sesi_id' => 'sesi-a', 'soal_id' => $s->id, 'jawaban' => $j]);

    $jawab($soal['pg'], $soal['pg']->opsi[0]->id);                                      // benar: 2
    $jawab($soal['kompleks'], [$soal['kompleks']->opsi[0]->id]);                       // 1 dari 2 kunci: 1
    $jawab($soal['isian'], ' Buku ');                                                  // benar: 2
    $jawab($soal['esai'], 'Melatih kesabaran.');
    $jodoh = $soal['jodoh']->opsi;
    $jawab($soal['jodoh'], [$jodoh[0]->id => $jodoh[0]->id, $jodoh[1]->id => $jodoh[0]->id]); // 1 dari 2: 1

    jalankan(SelesaikanUjian::class, $aktor, ['peserta_id' => $pid, 'sesi_id' => 'sesi-a']);
    $p->refresh();
    expect($p->status)->toBe(StatusPeserta::Selesai)
        ->and((float) $p->skor)->toBe(6.0)
        ->and((float) $p->skor_maks)->toBe(10.0)
        ->and($p->perlu_koreksi)->toBeTrue();

    $guru = $k['ustadz']->user;
    expect(fn () => jalankan(KirimNilaiUjian::class, $guru, ['ujian_id' => $ujian->id]))->toThrow(ValidationException::class, 'esai');

    $esai = Jawaban::query()->where('soal_id', $soal['esai']->id)->firstOrFail();
    expect(fn () => jalankan(KoreksiJawaban::class, $guru, ['jawaban_id' => $esai->id, 'skor' => 3]))->toThrow(ValidationException::class);
    jalankan(KoreksiJawaban::class, $guru, ['jawaban_id' => $esai->id, 'skor' => 2, 'umpan_balik' => 'Bagus']);
    expect((float) $p->refresh()->nilai)->toBe(80.0)->and($p->perlu_koreksi)->toBeFalse();

    jalankan(KirimNilaiUjian::class, $guru, ['ujian_id' => $ujian->id]);
    expect((float) Nilai::query()->where('santri_id', $p->santri_id)->where('komponen_nilai_id', $k['komponen']['harian'])->value('angka'))->toBe(80.0);
});

it('menutup ujian mengumpulkan peserta yang masih mengerjakan, dan analisis butir tersimpan', function () {
    ['ujian' => $ujian, 'soal' => $soal, 'k' => $k] = ujianSiap(4);
    $peserta = UjianPeserta::query()->with('santri')->get();

    foreach ($peserta as $i => $p) {
        $pid = masukPeserta($p, $ujian, 'sesi-'.$i);
        $pilihan = $i < 2 ? $soal['pg']->opsi[0]->id : $soal['pg']->opsi[1]->id;
        jalankan(SimpanJawaban::class, Actor::pesertaUjian($pid), ['peserta_id' => $pid, 'sesi_id' => 'sesi-'.$i, 'soal_id' => $soal['pg']->id, 'jawaban' => $pilihan]);
    }

    jalankan(TutupUjian::class, $k['ustadz']->user, ['ujian_id' => $ujian->id]);
    expect(UjianPeserta::query()->where('status', '!=', 'selesai')->count())->toBe(0);

    $hasil = jalankan(AnalisisButirSoal::class, $k['ustadz']->user, ['ujian_id' => $ujian->id]);
    $butir = $hasil->data['butir'][$soal['pg']->id];

    expect($butir['p'])->toBe(0.5)
        ->and($butir['pengecoh'][$soal['pg']->opsi[1]->id]['berfungsi'])->toBeTrue()
        ->and($butir['pengecoh'][$soal['pg']->opsi[2]->id]['berfungsi'])->toBeFalse()
        ->and((float) Soal::query()->find($soal['pg']->id)->indeks_kesukaran)->toBe(0.5);
});

it('mengumpulkan otomatis pengerjaan yang melewati batas waktu lewat perintah terjadwal', function () {
    ['ujian' => $ujian] = ujianSiap(1);
    $p = UjianPeserta::query()->with('santri')->firstOrFail();
    masukPeserta($p, $ujian);

    hariUji('2026-12-14 09:05:00');
    $this->artisan('cbt:kumpulkan-kedaluwarsa')->assertSuccessful();

    expect($p->refresh()->status)->toBe(StatusPeserta::Selesai)
        ->and(UjianKejadian::query()->where('jenis', 'waktu_habis')->exists())->toBeTrue();
});

it('layar CBT: masuk lewat Livewire, simpan jawaban tanpa render, lalu selesai', function () {
    ['ujian' => $ujian, 'soal' => $soal] = ujianSiap(1);
    $p = UjianPeserta::query()->with('santri')->firstOrFail();

    $this->get(route('cbt.masuk'))->assertOk()->assertSee('Token ujian');

    Livewire::test(Masuk::class)
        ->set('nis', $p->santri->nis)->set('kode_akses', 'ZZZZZZ')->set('token', $ujian->token)
        ->call('masuk')->assertHasErrors('nis');

    Livewire::test(Masuk::class)
        ->set('nis', $p->santri->nis)->set('kode_akses', strtolower($p->kode_akses))->set('token', $ujian->token)
        ->call('masuk')->assertRedirect(route('cbt.ujian'));

    expect(SesiCbt::pesertaId())->toBe($p->id);

    $this->get(route('cbt.ujian'))->assertOk()->assertSee('UH Fiqih 1')->assertSee('lang="ar"', false)->assertSee('<math', false);

    $layar = Livewire::test(Kerjakan::class);
    $hasil = $layar->instance()->simpan($soal['pg']->id, $soal['pg']->opsi[0]->id, false);
    expect($hasil['ok'])->toBeTrue()->and(Jawaban::query()->count())->toBe(1);
    expect($layar->instance()->pindahTab(5)['ok'])->toBeTrue();
    expect($layar->instance()->detak())->toMatchArray(['status' => 'mengerjakan', 'sesi_sah' => true]);

    $layar->call('selesaikan')->assertSet('selesai', true)->assertSee('Jawaban sudah terkumpul');
    expect($p->refresh()->status)->toBe(StatusPeserta::Selesai)->and(SesiCbt::pesertaId())->toBeNull();
});
