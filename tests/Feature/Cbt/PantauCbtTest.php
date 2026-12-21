<?php

use App\Actions\Cbt\AksiMonitor;
use App\Actions\Cbt\CatatHadirUjian;
use App\Actions\Cbt\HapusSesi;
use App\Actions\Cbt\MulaiUjian;
use App\Actions\Cbt\SinkronUjian;
use App\Actions\Cbt\TugaskanPengawas;
use App\Actions\Ujian\DaftarkanPesertaEvent;
use App\Actions\Ujian\SimpanEvent;
use App\Actions\Ujian\UbahKelayakanPeserta;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Enums\RumpunMapel;
use App\Enums\StatusPeserta;
use App\Filament\Resources\JadwalCbt\JadwalCbtResource;
use App\Filament\Resources\JadwalCbt\Pages\PantauJadwalCbt;
use App\Models\Ruang;
use App\Models\UjianEventPeserta;
use App\Models\UjianPeserta;
use App\Models\UjianSesiArsip;
use App\Queries\Cbt\DataMonitor;
use App\Support\Cbt\TokenCbt;
use App\Support\Ujian\QrPeserta;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/** @param  list<UjianPeserta>  $peserta */
function aksiMonitor(string $aksi, array $peserta, ?int $menit = null, mixed $actor = null): ActionResult
{
    return jalankan(AksiMonitor::class, $actor ?? Actor::system(), ['aksi' => $aksi, 'peserta_ids' => array_map(fn (UjianPeserta $p): int => $p->id, $peserta), 'menit' => $menit]);
}

it('kunci menghentikan peserta, buka melanjutkan, tambah waktu dihitung dari yang terakhir', function () {
    ['peserta' => $p, 'soal' => $soal] = siapUjian(); // mulai 08.05, batas 09.05
    $kunci = mulaiUjian($p);
    $sinkron = fn (string $isi) => sbgPeserta($p, SinkronUjian::class, ['resume_key' => $kunci, 'jawaban_peserta' => [$soal['esai'] => $isi]])->data;

    expect(fn () => aksiMonitor('buka', [$p]))->toThrow(ValidationException::class, 'terkunci');
    aksiMonitor('kunci', [$p]);
    expect($sinkron('saat terkunci'))->toMatchArray(['status' => 'dikunci', 'terjawab' => 0])
        ->and(fn () => sbgPeserta($p, MulaiUjian::class, ['resume_key' => $kunci]))->toThrow(ValidationException::class, 'dikunci');

    aksiMonitor('buka', [$p], 10);
    expect($p->refresh()->batas_pada->format('H:i'))->toBe('09:15')->and($sinkron('setelah dibuka'))->toMatchArray(['status' => 'mengerjakan', 'terjawab' => 1]);

    aksiMonitor('kunci', [$p]);
    hariUji('2026-12-15 09:30:00');
    expect(fn () => aksiMonitor('buka', [$p]))->toThrow(ValidationException::class, 'sudah habis');
    aksiMonitor('tambah_waktu', [$p], 5); // deadline lewat → dari sekarang
    expect($p->refresh()->batas_pada->format('H:i'))->toBe('09:35')
        ->and(fn () => aksiMonitor('tambah_waktu', [$p], 121))->toThrow(ValidationException::class)
        ->and(fn () => aksiMonitor('tambah_waktu', [$p]))->toThrow(ValidationException::class);
});

it('hapus peringatan menaikkan generasi, reset login mencabut perangkat, kumpulkan menilai', function () {
    ['peserta' => $p, 'ujian' => $u] = siapUjian(['max_pelanggaran' => 3]);
    $kunci = mulaiUjian($p);
    $sinkron = fn (int $n, int $g) => sbgPeserta($p, SinkronUjian::class, ['resume_key' => $kunci, 'pelanggaran' => $n, 'pel_reset' => $g])->data;
    $sinkron(3, 0);

    aksiMonitor('hapus_peringatan', [$p]);
    expect($sinkron(3, 0))->toMatchArray(['pelanggaran' => 0, 'pel_reset' => 1, 'status' => 'mengerjakan']);

    aksiMonitor('reset_login', [$p]);
    expect(fn () => $sinkron(0, 1))->toThrow(ValidationException::class, 'direset')
        ->and(fn () => sbgPeserta($p, MulaiUjian::class, ['resume_key' => $kunci]))->toThrow(ValidationException::class, 'token')
        ->and(sbgPeserta($p, MulaiUjian::class, ['token' => TokenCbt::kini($u)['token']])->data['resume_key'])->toHaveLength(24);

    aksiMonitor('kumpulkan', [$p]);
    expect($p->refresh()->status)->toBe(StatusPeserta::Selesai)->and($p->skor_maks)->toEqual(10)
        ->and($p->kejadian()->orderBy('id')->pluck('jenis')->all())->toBe(['masuk', 'hapus_peringatan', 'reset', 'pindah_perangkat', 'dikumpulkan_pengawas'])
        ->and(fn () => aksiMonitor('kumpulkan', [$p]))->toThrow(ValidationException::class);
});

it('pengawas hanya bertindak dan melihat di ruang tugasnya', function () {
    ['peserta' => $a, 'ujian' => $u, 'jalur' => $j] = siapUjian();
    $r1 = Ruang::query()->create(['kode' => 'R1', 'nama' => 'Ruang Satu']);
    $r2 = Ruang::query()->create(['kode' => 'R2', 'nama' => 'Ruang Dua']);
    $b = UjianPeserta::query()->create(['ujian_id' => $u->id, 'santri_id' => santriUji($j['tmi'], $j['biasa'], ['nama' => 'Peserta Lain'])->id, 'kelas_id' => $j['biasa']->id, 'kode_akses' => 'BBBBB2', 'sesi_ke' => 1, 'ruang_id' => $r2->id]);
    $a->forceFill(['ruang_id' => $r1->id])->save();
    array_map(mulaiUjian(...), [$a, $b]);

    $pengawas = ustadzUji($j['tmi'], 'Pengawas Satu');
    $lain = ustadzUji($j['tmi'], 'Bukan Pengawas');
    jalankan(TugaskanPengawas::class, Actor::system(), ['ujian_id' => $u->id, 'pengawas' => [['pegawai_id' => $pengawas->id, 'ruang_id' => $r1->id]]]);

    expect(aksiMonitor('kunci', [$a], actor: $pengawas->user)->isOk())->toBeTrue()
        ->and(fn () => aksiMonitor('kunci', [$b], actor: $pengawas->user))->toThrow(AuthorizationException::class)
        ->and(fn () => aksiMonitor('kunci', [$a, $b], actor: $pengawas->user))->toThrow(AuthorizationException::class)
        ->and(fn () => aksiMonitor('buka', [$a], actor: $lain->user))->toThrow(AuthorizationException::class)
        ->and(fn () => jalankan(HapusSesi::class, $pengawas->user, ['peserta_id' => $a->id, 'alasan' => 'coba-coba']))->toThrow(AuthorizationException::class)
        ->and(fn () => jalankan(HapusSesi::class, pengguna('wakil_kurikulum', [$j['tmi']]), ['peserta_id' => $a->id, 'alasan' => 'coba-coba']))->toThrow(AuthorizationException::class);

    $url = JadwalCbtResource::getUrl('pantau', ['record' => $u]);
    masukSebagai($lain->user);
    $this->get($url)->assertNotFound();
    masukSebagai($pengawas->user);
    $this->get($url)->assertOk()->assertSee(TokenCbt::kini($u)['token']);
    Livewire::test(PantauJadwalCbt::class, ['record' => $u->id])->assertCanSeeTableRecords([$a])->assertCanNotSeeTableRecords([$b])
        ->assertTableActionHidden('hapus_sesi', $a)->callTableAction('buka', $a, ['menit' => null])->assertNotified();
    expect($a->refresh()->status)->toBe(StatusPeserta::Mengerjakan);
});

it('hapus sesi khusus admin: disalin ke arsip lalu peserta bisa mengulang', function () {
    ['peserta' => $p, 'soal' => $soal, 'jalur' => $j] = siapUjian();
    $kunci = mulaiUjian($p);
    sbgPeserta($p, SinkronUjian::class, ['resume_key' => $kunci, 'jawaban_peserta' => [$soal['esai'] => 'percobaan pertama']]);
    $admin = pengguna('admin_unit', [$j['tmi']]);

    expect(fn () => jalankan(HapusSesi::class, $admin, ['peserta_id' => $p->id, 'alasan' => '']))->toThrow(ValidationException::class)
        ->and(fn () => jalankan(HapusSesi::class, pengguna('admin_unit', [$j['smk']]), ['peserta_id' => $p->id, 'alasan' => 'unit lain']))->toThrow(AuthorizationException::class);
    jalankan(HapusSesi::class, $admin, ['peserta_id' => $p->id, 'alasan' => 'Listrik padam']);

    $arsip = UjianSesiArsip::query()->sole();
    expect($arsip->data['jawaban'][0]['jawaban'])->toBe('percobaan pertama')
        ->and(json_encode($arsip->data))->not->toContain($p->kode_akses)->not->toContain('resume_hash')
        ->and($p->refresh()->status)->toBe(StatusPeserta::Belum)->and($p->jawaban()->count())->toBe(0)
        ->and(mulaiUjian($p))->toHaveLength(24);
});

it('kehadiran: QR kartu sekali saja, kartu asing dan yang ditangguhkan ditolak, manual tercatat', function () {
    hariUji();
    $j = duaJalurUji();
    [$s, $t] = [santriUji($j['tmi'], $j['biasa'], ['nama' => 'Ahmad']), santriUji($j['tmi'], $j['biasa'], ['nama' => 'Bilal'])];
    $event = jalankan(SimpanEvent::class, Actor::system(), ['unit_id' => $j['tmi']->id, 'tahun_ajaran_id' => $j['biasa']->tahun_ajaran_id, 'semester' => 1, 'jenis_ujian' => 'PAS', 'nama' => 'PAS Ganjil',
        'moda_utama' => 'cbt', 'jalur' => 'keduanya', 'tanggal_mulai' => '2026-12-14', 'tanggal_selesai' => '2026-12-20', 'kelas_ids' => [$j['biasa']->id]])->data['id'];
    jalankan(DaftarkanPesertaEvent::class, Actor::system(), ['ujian_event_id' => $event]);
    $u = jadwalCbt(bankUntuk([$j['biasa']], RumpunMapel::KepesantrenanTmi, 'FIQ'), [$j['biasa']], ubah: ['ujian_event_id' => $event]);
    aktifkan($u);
    $kartu = fn ($santri) => UjianEventPeserta::query()->where('santri_id', $santri->id)->sole();
    $pindai = fn (string $qr) => jalankan(CatatHadirUjian::class, Actor::system(), ['ujian_id' => $u->id, 'qr' => $qr]);

    expect($pindai(QrPeserta::url($kartu($s)))->data)->toMatchArray(['nama' => 'Ahmad', 'sudah' => false])
        ->and($pindai(QrPeserta::token($kartu($s)))->data['sudah'])->toBeTrue()
        ->and(fn () => $pindai('https://contoh.test/verifikasi/ujian/palsu'))->toThrow(ValidationException::class, 'bukan kartu');
    jalankan(UbahKelayakanPeserta::class, Actor::system(), ['peserta_ids' => [$kartu($t)->id], 'status_kelayakan' => 'ditangguhkan', 'alasan' => 'Administrasi']);
    expect(fn () => $pindai(QrPeserta::token($kartu($t))))->toThrow(ValidationException::class, 'dikonfirmasi');

    $p = UjianPeserta::query()->where('ujian_id', $u->id)->where('santri_id', $t->id)->sole();
    jalankan(CatatHadirUjian::class, Actor::system(), ['ujian_id' => $u->id, 'peserta_ids' => [$p->id], 'status' => 'sakit']);
    expect($p->refresh()->only(['hadir_status', 'hadir_metode']))->toBe(['hadir_status' => 'sakit', 'hadir_metode' => 'manual'])
        ->and(app(DataMonitor::class)->ringkas($u, null))->toMatchArray(['total' => 2, 'hadir' => 1, 'belum' => 2])
        ->and(app(DataMonitor::class)->ringkas($u, []))->toMatchArray(['total' => 0, 'hadir' => 0]);

    masukSebagai(admin());
    Livewire::test(PantauJadwalCbt::class, ['record' => $u->id])->assertOk()->call('pindaiKartu', 'asal')->assertReturned(['ok' => false, 'pesan' => 'QR bukan kartu peserta ujian yang berlaku.']);
});
