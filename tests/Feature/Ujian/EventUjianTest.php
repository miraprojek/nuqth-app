<?php

use App\Actions\Ujian\AturRuangEvent;
use App\Actions\Ujian\CatatCetakKartu;
use App\Actions\Ujian\DaftarkanPesertaEvent;
use App\Actions\Ujian\PerbaruiQrPeserta;
use App\Actions\Ujian\SimpanEvent;
use App\Actions\Ujian\TempatkanPeserta;
use App\Actions\Ujian\UbahKelayakanPeserta;
use App\Actions\Ujian\UbahStatusEvent;
use App\Agent\Actor;
use App\Enums\StatusEvent;
use App\Enums\StatusKelayakan;
use App\Models\AuditLog;
use App\Models\Ruang;
use App\Models\TahunAjaran;
use App\Models\UjianEvent;
use App\Models\UjianEventPeserta;
use App\Models\UjianRuangEvent;
use App\Support\Dokumen\DokumenAkademik;
use App\Support\Settings;
use App\Support\Ujian\NomorPeserta;
use App\Support\Ujian\QrPeserta;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/** Input event dasar untuk duaJalurUji(). */
function inputEvent(array $j, array $ganti = []): array
{
    return [
        'unit_id' => $j['tmi']->id, 'tahun_ajaran_id' => $j['biasa']->tahun_ajaran_id, 'semester' => 1, 'jenis_ujian' => 'PAS', 'nama' => 'PAS Ganjil',
        'moda_utama' => 'campuran', 'jalur' => 'keduanya', 'tanggal_mulai' => '2026-12-14', 'tanggal_selesai' => '2026-12-20',
        'kelas_ids' => [$j['biasa']->id, $j['formal']->id], ...$ganti,
    ];
}

function ruangUji(string $kode, ?int $unitId = null): Ruang
{
    return Ruang::query()->create(['kode' => $kode, 'nama' => "Ruang {$kode}", 'unit_id' => $unitId]);
}

it('mendaftarkan santri dua rombel sekali saja dengan nomor berurutan, dan aman diulang', function () {
    hariUji();
    $j = duaJalurUji();
    $ganda = santriUji($j['tmi'], $j['biasa']);
    $ganda->riwayatKelas()->create(['kelas_id' => $j['formal']->id, 'tahun_ajaran_id' => $j['formal']->tahun_ajaran_id, 'tipe_rombel' => 'formal', 'status' => 'aktif', 'mulai' => '2026-07-13']);
    santriUji($j['smk'], $j['formal']);

    $id = jalankan(SimpanEvent::class, Actor::system(), inputEvent($j))->data['id'];
    expect(jalankan(DaftarkanPesertaEvent::class, Actor::system(), ['ujian_event_id' => $id])->data)->toBe(['baru' => 2, 'total' => 2])
        ->and(jalankan(DaftarkanPesertaEvent::class, Actor::system(), ['ujian_event_id' => $id])->data)->toBe(['baru' => 0, 'total' => 2])
        ->and(UjianEventPeserta::query()->orderBy('no_peserta')->pluck('no_peserta')->all())->toBe(['PAS26271-0001', 'PAS26271-0002'])
        ->and(UjianEventPeserta::query()->where('santri_id', $ganda->id)->value('kelas_id'))->toBe($j['biasa']->id);

    // Nomor sudah terbit: identitas event terkunci, tetapi nama masih boleh diubah.
    expect(fn () => jalankan(SimpanEvent::class, Actor::system(), inputEvent($j, ['ujian_event_id' => $id, 'jenis_ujian' => 'PAT'])))->toThrow(ValidationException::class)
        ->and(jalankan(SimpanEvent::class, Actor::system(), inputEvent($j, ['ujian_event_id' => $id, 'nama' => 'PAS Baru']))->isOk())->toBeTrue()
        ->and(fn () => jalankan(SimpanEvent::class, Actor::system(), inputEvent($j, ['ujian_event_id' => $id, 'kelas_ids' => [$j['formal']->id]])))->toThrow(ValidationException::class);
});

it('menolak rombel yang salah jalur, salah periode, atau di luar cakupan unit', function () {
    hariUji();
    $j = duaJalurUji();
    $lama = kelasUji($j['tmi'], taAktif($j['tmi'], '2025/2026', false), '3 TMI A', 3);

    expect(fn () => jalankan(SimpanEvent::class, Actor::system(), inputEvent($j, ['jalur' => 'pondok_tmi'])))->toThrow(ValidationException::class, 'bukan jalur')
        ->and(fn () => jalankan(SimpanEvent::class, Actor::system(), inputEvent($j, ['kelas_ids' => [$lama->id]])))->toThrow(ValidationException::class, 'tahun ajaran')
        ->and(fn () => jalankan(SimpanEvent::class, pengguna('admin_unit', [$j['tmi']]), inputEvent($j)))->toThrow(ValidationException::class, 'cakupan unit')
        ->and(fn () => jalankan(SimpanEvent::class, pengguna('admin_unit', [$j['smk']]), inputEvent($j)))->toThrow(AuthorizationException::class)
        ->and(fn () => jalankan(SimpanEvent::class, pengguna('ustadz', [$j['tmi']]), inputEvent($j)))->toThrow(AuthorizationException::class)
        ->and(fn () => jalankan(SimpanEvent::class, Actor::system(), inputEvent($j, ['pola_no_peserta' => '{JENIS}-TANPA'])))->toThrow(ValidationException::class, 'URUT');
});

it('siklus bergerak satu langkah, butuh peserta untuk berlangsung, dan arsip final', function () {
    hariUji();
    $j = duaJalurUji();
    $s = Actor::system();
    $id = jalankan(SimpanEvent::class, $s, inputEvent($j))->data['id'];
    $ke = fn (string $status) => jalankan(UbahStatusEvent::class, $s, ['ujian_event_id' => $id, 'status' => $status]);

    expect(fn () => $ke('berlangsung'))->toThrow(ValidationException::class);
    $ke('persiapan');
    expect(fn () => $ke('berlangsung'))->toThrow(ValidationException::class, 'peserta');
    santriUji($j['tmi'], $j['biasa']);
    jalankan(DaftarkanPesertaEvent::class, $s, ['ujian_event_id' => $id]);
    foreach (['berlangsung', 'persiapan', 'berlangsung', 'koreksi', 'selesai', 'arsip'] as $t) {
        $ke($t);
    }
    expect(UjianEvent::query()->findOrFail($id)->status)->toBe(StatusEvent::Arsip)
        ->and(fn () => $ke('selesai'))->toThrow(ValidationException::class);
});

it('menempatkan peserta sesuai kapasitas dan pemisahan jenis kelamin', function () {
    hariUji();
    $j = duaJalurUji();
    $s = Actor::system();
    foreach (['L', 'P', 'L', 'P', 'L'] as $jk) {
        santriUji($j['tmi'], $j['biasa'], ['jk' => $jk]);
    }
    $id = jalankan(SimpanEvent::class, $s, inputEvent($j, ['pisah_jk' => true]))->data['id'];
    jalankan(DaftarkanPesertaEvent::class, $s, ['ujian_event_id' => $id]);
    [$a, $b] = [ruangUji('A'), ruangUji('B')];
    $atur = fn (array $ruang) => jalankan(AturRuangEvent::class, $s, ['ujian_event_id' => $id, 'ruang' => $ruang]);

    $atur([['ruang_id' => $a->id, 'baris' => 1, 'kolom' => 2]]);
    // Smart Seating (12C-2): ruang tanpa tanda dibagi otomatis; satu ruang 2 kursi jatuh ke L (sisa paling seimbang).
    expect(jalankan(TempatkanPeserta::class, $s, ['ujian_event_id' => $id])->data)->toBe(['ditempatkan' => 2, 'belum' => 3])
        ->and(UjianRuangEvent::query()->sole()->jk_khusus?->value)->toBe('L')
        ->and(UjianRuangEvent::query()->sole()->jk_otomatis)->toBeTrue();

    $atur([['ruang_id' => $a->id, 'baris' => 1, 'kolom' => 2, 'jk_khusus' => 'L'], ['ruang_id' => $b->id, 'baris' => 2, 'kolom' => 2, 'jk_khusus' => 'P']]);
    expect(jalankan(TempatkanPeserta::class, $s, ['ujian_event_id' => $id])->data)->toBe(['ditempatkan' => 2, 'belum' => 1]);
    foreach (UjianEventPeserta::query()->with('santri')->whereNotNull('ruang_id')->get() as $p) {
        expect($p->ruang_id)->toBe($p->santri->jk->value === 'L' ? $a->id : $b->id);
    }

    // Denah mengecil: kursi di luar denah dilepas.
    $hasil = $atur([['ruang_id' => $a->id, 'baris' => 1, 'kolom' => 1, 'jk_khusus' => 'L'], ['ruang_id' => $b->id, 'baris' => 2, 'kolom' => 2, 'jk_khusus' => 'P']]);
    expect($hasil->data['dilepas'])->toBe(1);
});

it('verifikasi QR publik hanya menampilkan data minimum dan menolak token palsu atau lama', function () {
    hariUji();
    $j = duaJalurUji();
    $s = Actor::system();
    $santri = santriUji($j['tmi'], $j['biasa'], ['nama' => 'Ahmad Fauzi Rahman', 'nis' => '2026070123']);
    $id = jalankan(SimpanEvent::class, $s, inputEvent($j))->data['id'];
    jalankan(DaftarkanPesertaEvent::class, $s, ['ujian_event_id' => $id]);
    $p = UjianEventPeserta::query()->sole();
    $url = QrPeserta::url($p);

    // Tidak ada data pribadi di dalam token.
    expect($url)->not->toContain($p->no_peserta)->not->toContain($santri->nis);
    $this->get($url)->assertOk()->assertSee('Kartu tidak aktif');

    jalankan(UbahStatusEvent::class, $s, ['ujian_event_id' => $id, 'status' => 'persiapan']);
    $this->get($url)->assertOk()->assertSee('Kartu berlaku')->assertSee($p->no_peserta)->assertSee('Ahmad F••• R•••')
        ->assertDontSee('Fauzi')->assertDontSee($santri->nis)->assertDontSee($p->kode_akses)->assertDontSee($j['biasa']->nama)
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertHeader('Referrer-Policy', 'no-referrer');

    jalankan(UbahKelayakanPeserta::class, $s, ['peserta_ids' => [$p->id], 'status_kelayakan' => 'ditangguhkan', 'alasan' => 'Tunggakan administrasi']);
    $this->get($url)->assertOk()->assertSee('Hubungi panitia')->assertDontSee('Tunggakan')->assertDontSee('ditangguhkan', false);

    $token = QrPeserta::token($p);
    $this->get('/verifikasi/ujian/'.substr($token, 0, -1).($token[-1] === 'a' ? 'b' : 'a'))->assertNotFound();
    $this->get('/verifikasi/ujian/'.$p->qr_acak)->assertNotFound();

    $kode = $p->kode_akses;
    jalankan(PerbaruiQrPeserta::class, $s, ['peserta_id' => $p->id]);
    $p->refresh();
    $this->get($url)->assertNotFound();
    expect($p->kode_akses)->not->toBe($kode)->and(QrPeserta::cari(QrPeserta::url($p))?->id)->toBe($p->id)
        ->and(AuditLog::query()->get()->toJson())->not->toContain($p->qr_acak)->not->toContain($p->kode_akses);
});

it('kelayakan wajib beralasan dan kartu yang ditangguhkan tidak ikut dicetak', function () {
    hariUji();
    $j = duaJalurUji();
    $admin = pengguna('admin_unit', [$j['tmi'], $j['smk']]);
    santriUji($j['tmi'], $j['biasa']);
    santriUji($j['tmi'], $j['biasa']);
    $id = jalankan(SimpanEvent::class, $admin, inputEvent($j))->data['id'];
    jalankan(DaftarkanPesertaEvent::class, $admin, ['ujian_event_id' => $id]);
    [$a, $b] = UjianEventPeserta::query()->orderBy('id')->get()->all();

    expect(fn () => jalankan(CatatCetakKartu::class, $admin, ['ujian_event_id' => $id]))->toThrow(ValidationException::class, 'Persiapan');
    jalankan(UbahStatusEvent::class, $admin, ['ujian_event_id' => $id, 'status' => 'persiapan']);
    expect(fn () => jalankan(UbahKelayakanPeserta::class, $admin, ['peserta_ids' => [$a->id], 'status_kelayakan' => 'ditangguhkan']))->toThrow(ValidationException::class);
    jalankan(UbahKelayakanPeserta::class, $admin, ['peserta_ids' => [$a->id], 'status_kelayakan' => 'ditangguhkan', 'alasan' => 'Belum lengkap']);
    expect($a->refresh()->status_kelayakan)->toBe(StatusKelayakan::Ditangguhkan)->and($a->diputuskan_oleh)->toBe($admin->id)
        ->and(jalankan(CatatCetakKartu::class, $admin, ['ujian_event_id' => $id])->data['peserta_ids'])->toBe([$b->id]);

    masukSebagai($admin);
    $pdf = $this->get(route('filament.admin.akademik.kartu-event', ['ujianEvent' => $id]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(substr((string) $pdf->getContent(), 0, 4))->toBe('%PDF');

    masukSebagai(pengguna('admin_unit', [unit('LAIN', 'smp')]));
    $this->get(route('filament.admin.akademik.kartu-event', ['ujianEvent' => $id]))->assertNotFound();
});

it('nomor peserta mengikuti pola', function () {
    $j = duaJalurUji();
    $event = new UjianEvent(['semester' => 2, 'jenis_ujian' => 'Syafahi', 'pola_no_peserta' => '{UNIT}/{TINGKAT}/{JENIS}-{TA}-{SMT}-{URUT}']);
    $event->setRelation('unit', $j['tmi'])->setRelation('tahunAjaran', TahunAjaran::query()->findOrFail($j['biasa']->tahun_ajaran_id));

    expect(NomorPeserta::buat($event, $j['biasa'], 7))->toBe('TMI/4/SYAFAHI-2627-2-007')
        ->and(NomorPeserta::sah('{URUT:4}'))->toBeTrue()->and(NomorPeserta::sah('<b>{URUT}'))->toBeFalse();
});

it('delapan kartu peserta muat dalam satu lembar A4 walau nama event dan pondok panjang', function () {
    hariUji();
    app(Settings::class)->set('pondok.nama', 'Pondok Pesantren Terpadu Darul Nuqth Al-Islamiyah');
    $j = duaJalurUji();
    $admin = pengguna('admin_unit', [$j['tmi'], $j['smk']]);
    foreach (range(1, 8) as $n) {
        santriUji($j['tmi'], $j['biasa']);
    }
    $id = jalankan(SimpanEvent::class, $admin, inputEvent($j, ['nama' => 'Penilaian Akhir Semester Kepesantrenan Ganjil 2026/2027']))->data['id'];
    jalankan(DaftarkanPesertaEvent::class, $admin, ['ujian_event_id' => $id]);
    $pdf = app(DokumenAkademik::class)->kartuEvent(UjianEvent::query()->withoutGlobalScopes()->findOrFail($id), UjianEventPeserta::query()->orderBy('id')->pluck('id')->all());

    preg_match_all('~/Count (\d+)~', $pdf, $halaman);
    expect(max(array_map(intval(...), $halaman[1])))->toBe(1);
});
