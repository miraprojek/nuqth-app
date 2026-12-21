<?php

use App\Actions\Cbt\CatatPelanggaran;
use App\Actions\Cbt\KumpulkanUjian;
use App\Actions\Cbt\MulaiUjian;
use App\Actions\Cbt\SimpanSoalBank;
use App\Actions\Cbt\SinkronUjian;
use App\Actions\Ujian\DaftarkanPesertaEvent;
use App\Actions\Ujian\SimpanEvent;
use App\Actions\Ujian\UbahKelayakanPeserta;
use App\Agent\Actor;
use App\Enums\RumpunMapel;
use App\Enums\StatusPeserta;
use App\Livewire\Cbt\Masuk;
use App\Livewire\Cbt\Ruang;
use App\Models\AuditLog;
use App\Models\Jawaban;
use App\Models\UjianEventPeserta;
use App\Models\UjianKejadian;
use App\Models\UjianPeserta;
use App\Queries\Ai\KonteksTutor;
use App\Support\Cbt\TokenCbt;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/** Semua jawaban benar dalam kunci asli. @param  array<string, int>  $soal
 * @return array<int, mixed> */
function jawabanBenar(array $soal): array
{
    return [$soal['pg'] => 'C', $soal['pg_kompleks'] => ['A', 'B'], $soal['bs'] => ['1' => 'B', '2' => 'S'], $soal['menjodohkan'] => ['1' => 'a', '2' => 'b'], $soal['esai'] => 'Wudhu diawali dengan niat.'];
}

it('token berganti tiap interval, jendela sebelumnya diterima, dan hanya berlaku di masa ujian', function () {
    ['ujian' => $u] = siapUjian(['token_interval_menit' => 5]);
    $kini = TokenCbt::kini($u);

    expect($kini['token'])->toMatch('/^[A-HJ-NP-Z2-9]{6}$/')
        ->and($kini['sisa'])->toBe(300)
        ->and(TokenCbt::cocok($u, strtolower($kini['token'])))->toBeTrue()
        ->and(TokenCbt::cocok($u, $kini['token'], now()->addMinutes(9)))->toBeTrue()
        ->and(TokenCbt::cocok($u, $kini['token'], now()->addMinutes(10)))->toBeFalse()
        ->and(TokenCbt::pada($u->id, 5, now()))->not->toBe(TokenCbt::pada($u->id + 1, 5, now()))
        ->and(TokenCbt::tersedia($u, $u->mulai->copy()->subMinutes(30)))->toBeTrue()
        ->and(TokenCbt::kini($u, $u->mulai->copy()->subMinutes(31)))->toBeNull()
        ->and(TokenCbt::kini($u, $u->selesai->copy()->addSecond()))->toBeNull();
});

it('hanya bisa mulai dalam jam sesi, dengan token, dan mengunci bank', function () {
    ['ujian' => $u, 'peserta' => $p, 'bank' => $bank] = siapUjian();
    $token = fn (): array => ['token' => TokenCbt::kini($u)['token'] ?? null];

    hariUji('2026-12-15 07:59:00');
    expect(fn () => sbgPeserta($p, MulaiUjian::class, $token()))->toThrow(ValidationException::class, 'baru dimulai');
    hariUji('2026-12-15 08:15:01');
    expect(fn () => sbgPeserta($p, MulaiUjian::class, $token()))->toThrow(ValidationException::class, 'Batas masuk');
    hariUji('2026-12-15 08:15:00');
    expect(fn () => sbgPeserta($p, MulaiUjian::class))->toThrow(ValidationException::class, 'token')
        ->and(fn () => sbgPeserta($p, MulaiUjian::class, ['token' => 'AAAAAA']))->toThrow(ValidationException::class, 'salah')
        ->and($bank->refresh()->terkunci())->toBeFalse();

    expect(mulaiUjian($p))->toHaveLength(24);
    $p->refresh();
    expect($p->status)->toBe(StatusPeserta::Mengerjakan)
        // min(mulai + durasi, akhir jendela sesi 08.00 + 15 + 60)
        ->and($p->batas_pada->format('H:i'))->toBe('09:15')
        ->and([$p->hadir_status, $p->hadir_metode])->toBe(['hadir', 'ujian'])
        ->and($bank->refresh()->terkunci())->toBeTrue()
        ->and(fn () => jalankan(SimpanSoalBank::class, Actor::system(), ['bank_soal_id' => $bank->id, 'jenis' => 'esai', 'pertanyaan' => 'Baru', 'opsi_json' => null, 'kunci_json' => ['rubrik' => '', 'kata_kunci' => []]]))->toThrow(ValidationException::class);
});

it('satu perangkat aktif: refresh lanjut tanpa token, perangkat lain wajib token dan menghentikan yang lama', function () {
    ['peserta' => $p, 'soal' => $soal] = siapUjian();
    $lama = mulaiUjian($p);
    $urutan = $p->refresh()->urutan_soal_json;

    expect(sbgPeserta($p, MulaiUjian::class, ['resume_key' => $lama])->data)->not->toHaveKey('resume_key')
        ->and(fn () => sbgPeserta($p, MulaiUjian::class))->toThrow(ValidationException::class, 'token');

    hariUji('2026-12-15 08:20:00'); // pindah perangkat tetap boleh setelah batas masuk
    $baru = mulaiUjian($p);
    expect($baru)->not->toBe($lama)
        ->and($p->refresh()->urutan_soal_json)->toEqual($urutan)
        ->and(fn () => sbgPeserta($p, SinkronUjian::class, ['resume_key' => $lama, 'jawaban_peserta' => [$soal['esai'] => 'curang']]))->toThrow(ValidationException::class, 'perangkat lain')
        ->and(sbgPeserta($p, SinkronUjian::class, ['resume_key' => $baru, 'jawaban_peserta' => [$soal['esai'] => 'sah'], 'ragu' => [$soal['esai'] => true]])->data['terjawab'])->toBe(1)
        ->and(Jawaban::query()->where('ujian_peserta_id', $p->id)->sole()->only(['jawaban', 'ragu']))->toBe(['jawaban' => 'sah', 'ragu' => true]);
});

it('peserta lain, pengguna biasa, dan agen tidak bisa menulis sesi peserta', function () {
    ['peserta' => $p] = siapUjian();
    $lain = UjianPeserta::query()->create(['ujian_id' => $p->ujian_id, 'santri_id' => santriUji($p->santri->unit, $p->kelas)->id, 'kelas_id' => $p->kelas_id, 'kode_akses' => 'LAIN22']);

    expect(fn () => sbgPeserta($lain, MulaiUjian::class, ['peserta_id' => $p->id]))->toThrow(AuthorizationException::class)
        ->and(fn () => jalankan(SinkronUjian::class, admin(), ['peserta_id' => $p->id]))->toThrow(AuthorizationException::class)
        ->and(fn () => jalankan(KumpulkanUjian::class, agentActor(), ['peserta_id' => $p->id]))->toThrow(AuthorizationException::class);
});

it('kunci, rubrik, dan pembahasan tidak pernah sampai ke browser untuk kelima tipe', function () {
    ['peserta' => $p, 'santri' => $s, 'soal' => $soal] = siapUjian(['acak_soal' => true, 'acak_opsi' => true]);
    $c = Livewire::withoutLazyLoading()->test(Masuk::class)->set('nis', $s->nis)->set('kode_akses', $p->kode_akses)->call('masuk');
    $c->assertRedirect(route('cbt.ruang', ['peserta' => $p->id]));

    $r = Livewire::test(Ruang::class, ['peserta' => $p->id])->set('token', TokenCbt::kini($p->ujian)['token'])->call('mulai')->assertSet('tahap', 'kerja')->assertSee('Tanya menjodohkan');
    $kunci = Cookie::queued("cbt_lanjut_{$p->id}")->getValue();
    $sinkron = Livewire::withCookies(["cbt_lanjut_{$p->id}" => $kunci])->test(Ruang::class, ['peserta' => $p->id])->assertSet('tahap', 'kerja')
        ->call('sinkron', [$soal['esai'] => 'jawab'], [], 0, 0);

    foreach ([$r->html(), json_encode($r->snapshot), $sinkron->html(), json_encode($sinkron->effects), json_encode($sinkron->snapshot)] as $isi) {
        expect($isi)->not->toContain('RAHASIA')->not->toContain('rahasiakata')->not->toContain('kunci_json')->not->toContain('rubrik')->not->toContain($kunci);
    }

    expect($r->snapshot['data'])->toHaveKeys(['pesertaId', 'tahap', 'token'])->toHaveCount(3)
        ->and($sinkron->effects['returns'][0])->toMatchArray(['ok' => true, 'terjawab' => 1])
        // Audit tidak menyimpan kunci perangkat maupun jawaban.
        ->and(AuditLog::query()->get()->toJson())->not->toContain($kunci);

    // Kode kolom kanan menurut posisi tampil, bukan huruf asli.
    $urut = collect($p->refresh()->urutan_soal_json)->firstWhere('id', $soal['menjodohkan']);
    expect($urut['k'])->toEqualCanonicalizing(['a', 'b', 'c'])->and($r->html())->toContain('A. '.['a' => 'buku', 'b' => 'pena', 'c' => 'meja'][$urut['k'][0]]);
});

it('opsi diacak tidak mengubah skor; nilai kosong selama esai belum dinilai', function () {
    ['peserta' => $p, 'soal' => $soal] = siapUjian(['acak_soal' => true, 'acak_opsi' => true]);
    $kunci = mulaiUjian($p);
    $h = sbgPeserta($p, KumpulkanUjian::class, ['resume_key' => $kunci, 'jawaban_peserta' => kodeTampil($p, jawabanBenar($soal))]);
    $p->refresh();

    expect($h->data['status'])->toBe('selesai')
        ->and($p->nilai_objektif)->toEqual(8)->and($p->skor_maks)->toEqual(10)
        ->and($p->nilai)->toBeNull()->and($p->perlu_koreksi)->toBeTrue()
        ->and($p->resume_hash)->toBeNull();

    $esai = $p->jawaban()->where('soal_id', $soal['esai'])->sole();
    expect($esai->skor)->toBeNull()->and((float) $esai->skor_saran)->toBe(2.0)->and($esai->sumber_saran)->toBe('kata_kunci')
        ->and(sbgPeserta($p, KumpulkanUjian::class, ['resume_key' => $kunci])->message)->toBe('Jawaban sudah dikumpulkan.')
        ->and(fn () => sbgPeserta($p, MulaiUjian::class))->toThrow(ValidationException::class, 'sudah menyelesaikan');
});

it('jawaban diterima sampai deadline + 120 detik, sesudahnya diabaikan dan sesi ditutup', function () {
    ['peserta' => $p, 'soal' => $soal] = siapUjian();
    $kunci = mulaiUjian($p); // batas 09.05
    $kirim = fn (string $isi) => sbgPeserta($p, SinkronUjian::class, ['resume_key' => $kunci, 'jawaban_peserta' => [$soal['esai'] => $isi]])->data;

    hariUji('2026-12-15 09:07:00');
    expect($kirim('tepat waktu'))->toMatchArray(['status' => 'mengerjakan', 'sisa' => 0])
        ->and(app(KonteksTutor::class)->sedangUjian($p->santri))->toBeTrue();
    hariUji('2026-12-15 09:07:01');
    expect($kirim('terlambat')['status'])->toBe('selesai')
        ->and(Jawaban::query()->where('soal_id', $soal['esai'])->sole()->jawaban)->toBe('tepat waktu');
});

it('penyapu 5 menit menutup sesi kedaluwarsa saja, dan aman diulang', function () {
    ['peserta' => $p] = siapUjian();
    mulaiUjian($p);

    hariUji('2026-12-15 09:07:00');
    $this->artisan('cbt:tutup-sesi')->expectsOutputToContain('0 sesi');
    hariUji('2026-12-15 09:10:00');
    $this->artisan('cbt:tutup-sesi')->expectsOutputToContain('1 sesi');
    expect($p->refresh()->status)->toBe(StatusPeserta::Selesai)->and($p->kejadian()->where('jenis', 'waktu_habis')->count())->toBe(1);
    $this->artisan('cbt:tutup-sesi')->expectsOutputToContain('0 sesi');
});

it('pelanggaran melewati batas dikumpulkan paksa; kejadian rangkap 1 detik dihitung satu', function () {
    ['peserta' => $p, 'soal' => $soal] = siapUjian(['max_pelanggaran' => 2]);
    $kunci = mulaiUjian($p);
    $langgar = fn (string $jenis, int $browser = 0, int $reset = 0) => sbgPeserta($p, CatatPelanggaran::class, ['resume_key' => $kunci, 'jenis' => $jenis, 'pelanggaran' => $browser, 'pel_reset' => $reset, 'jawaban_peserta' => [$soal['esai'] => 'tersimpan']])->data;

    expect($langgar('tab')['pelanggaran'])->toBe(1)->and($langgar('blur')['pelanggaran'])->toBe(1);
    hariUji('2026-12-15 08:06:00');
    expect($langgar('fullscreen'))->toMatchArray(['pelanggaran' => 2, 'status' => 'mengerjakan']);
    hariUji('2026-12-15 08:07:00');
    expect($langgar('tab'))->toMatchArray(['pelanggaran' => 3, 'status' => 'dikick'])
        ->and($p->refresh()->status)->toBe(StatusPeserta::Dikick)
        ->and($p->jawaban()->where('soal_id', $soal['esai'])->sole()->jawaban)->toBe('tersimpan')
        ->and(UjianKejadian::query()->where('ujian_peserta_id', $p->id)->whereIn('jenis', CatatPelanggaran::JENIS)->count())->toBe(3);
});

it('hitungan browser yang lebih besar dipakai, kecuali dari generasi peringatan lama', function () {
    ['peserta' => $p] = siapUjian();
    $kunci = mulaiUjian($p);
    $sinkron = fn (int $n, int $reset) => sbgPeserta($p, SinkronUjian::class, ['resume_key' => $kunci, 'pelanggaran' => $n, 'pel_reset' => $reset])->data;

    expect($sinkron(2, 0)['pelanggaran'])->toBe(2)->and($sinkron(1, 0)['pelanggaran'])->toBe(2);
    $p->refresh()->forceFill(['pelanggaran' => 0, 'pel_reset' => 1])->save();
    expect($sinkron(2, 0))->toMatchArray(['pelanggaran' => 0, 'pel_reset' => 1])
        ->and($sinkron(1, 1)['pelanggaran'])->toBe(1)
        ->and($sinkron(4, 1)['status'])->toBe('dikick');
});

it('AI Tutor terkunci saat mengerjakan atau dikunci pengawas, terbuka setelah selesai', function () {
    ['peserta' => $p, 'santri' => $s] = siapUjian();
    $terkunci = fn (): bool => app(KonteksTutor::class)->sedangUjian($s);

    expect($terkunci())->toBeFalse();
    $kunci = mulaiUjian($p);
    expect($terkunci())->toBeTrue();
    $p->refresh()->forceFill(['status' => StatusPeserta::Dikunci])->save();
    expect($terkunci())->toBeTrue();
    $p->forceFill(['status' => StatusPeserta::Mengerjakan])->save();
    sbgPeserta($p, KumpulkanUjian::class, ['resume_key' => $kunci]);
    expect($terkunci())->toBeFalse();
});

it('jadwal event: masuk dengan nomor peserta, ditolak bila ditangguhkan', function () {
    hariUji();
    $j = duaJalurUji();
    $s = santriUji($j['tmi'], $j['biasa']);
    $event = jalankan(SimpanEvent::class, Actor::system(), ['unit_id' => $j['tmi']->id, 'tahun_ajaran_id' => $j['biasa']->tahun_ajaran_id, 'semester' => 1, 'jenis_ujian' => 'PAS', 'nama' => 'PAS Ganjil',
        'moda_utama' => 'campuran', 'jalur' => 'keduanya', 'tanggal_mulai' => '2026-12-14', 'tanggal_selesai' => '2026-12-20', 'kelas_ids' => [$j['biasa']->id]])->data['id'];
    jalankan(DaftarkanPesertaEvent::class, Actor::system(), ['ujian_event_id' => $event]);
    $u = jadwalCbt(bankUntuk([$j['biasa']], RumpunMapel::KepesantrenanTmi, 'FIQ'), [$j['biasa']], ubah: ['ujian_event_id' => $event, 'pakai_token' => false]);
    aktifkan($u);
    hariUji('2026-12-15 08:05:00');
    $p = UjianPeserta::query()->where('ujian_id', $u->id)->sole();
    $kartu = UjianEventPeserta::query()->where('santri_id', $s->id)->sole();

    Livewire::test(Masuk::class)->set('nis', $kartu->no_peserta)->set('kode_akses', 'SALAH2')->call('masuk')->assertHasErrors()->assertNoRedirect();
    Livewire::test(Masuk::class)->set('nis', $kartu->no_peserta)->set('kode_akses', $kartu->kode_akses)->call('masuk')->assertRedirect(route('cbt.ruang', ['peserta' => $p->id]));

    jalankan(UbahKelayakanPeserta::class, Actor::system(), ['peserta_ids' => [$kartu->id], 'status_kelayakan' => 'ditangguhkan', 'alasan' => 'Tunggakan rahasia']);
    Livewire::test(Ruang::class, ['peserta' => $p->id])->call('mulai')->assertHasErrors('token')->assertSee('perlu dikonfirmasi')->assertDontSee('Tunggakan');
    jalankan(UbahKelayakanPeserta::class, Actor::system(), ['peserta_ids' => [$kartu->id], 'status_kelayakan' => 'dispensasi', 'alasan' => 'Surat orang tua']);
    Livewire::test(Ruang::class, ['peserta' => $p->id])->call('mulai')->assertSet('tahap', 'kerja');
});

it('ruang ujian hanya untuk pemegang kode atau akun santri pemilik; wali tidak bisa masuk', function () {
    ['peserta' => $p, 'santri' => $s] = siapUjian(['pakai_token' => false, 'tampilkan_nilai' => true]);
    $this->get(route('cbt.ruang', ['peserta' => $p->id]))->assertRedirect(route('cbt.masuk'));

    $akun = pengguna('santri');
    $s->forceFill(['user_id' => $akun->id])->save();
    $lain = pengguna('santri');
    masukSebagai($lain);
    $this->get(route('cbt.ruang', ['peserta' => $p->id]))->assertRedirect(route('cbt.masuk'));
    masukSebagai($akun);
    $this->get('/portal')->assertOk()->assertSee('Bisa dimulai');
    $this->get(route('cbt.ruang', ['peserta' => $p->id]))->assertOk()->assertSee('Mulai mengerjakan');

    $c = Livewire::test(Ruang::class, ['peserta' => $p->id])->call('mulai')->assertSet('tahap', 'kerja');
    $kunci = Cookie::queued("cbt_lanjut_{$p->id}")->getValue();
    Livewire::withCookies(["cbt_lanjut_{$p->id}" => $kunci])->test(Ruang::class, ['peserta' => $p->id])->call('kumpulkan')->assertSet('tahap', 'selesai')->assertSee('menunggu koreksi');
});
