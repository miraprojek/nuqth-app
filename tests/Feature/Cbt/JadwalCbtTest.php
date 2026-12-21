<?php

use App\Actions\Akademik\Ujian\TerbitkanUjian;
use App\Actions\Cbt\BagiSesi;
use App\Actions\Cbt\DuplikatJadwal;
use App\Actions\Cbt\HapusJadwal;
use App\Actions\Cbt\SimpanJadwal;
use App\Actions\Cbt\SimpanSoalBank;
use App\Actions\Cbt\TugaskanPengawas;
use App\Actions\Cbt\UbahStatusJadwal;
use App\Actions\Ujian\DaftarkanPesertaEvent;
use App\Actions\Ujian\SimpanEvent;
use App\Agent\Actor;
use App\Enums\KeadaanJadwal;
use App\Enums\RumpunMapel;
use App\Enums\StatusPeserta;
use App\Filament\Resources\JadwalCbt\JadwalCbtResource;
use App\Filament\Resources\JadwalCbt\Pages\CreateJadwalCbt;
use App\Filament\Resources\JadwalCbt\Pages\KelolaJadwalCbt;
use App\Filament\Resources\JadwalCbt\Pages\ListJadwalCbt;
use App\Filament\Resources\Ujian\Pages\ListUjian;
use App\Models\BankSoal;
use App\Models\Kelas;
use App\Models\Mapel;
use App\Models\MapelKelas;
use App\Models\Ruang;
use App\Models\Ujian;
use App\Models\UjianPeserta;
use App\Support\Cbt\AksesPantau;
use App\Support\Cbt\JendelaSesi;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/** Bank berisi $soal butir PG untuk mapel tertentu. */
function bankIsi(Mapel $mapel, int $soal = 3): BankSoal
{
    $bank = BankSoal::query()->create(['unit_id' => $mapel->unit_id, 'mapel_id' => $mapel->id, 'nama' => "Bank {$mapel->kode}"]);

    for ($i = 0; $i < $soal; $i++) {
        jalankan(SimpanSoalBank::class, Actor::system(), ['bank_soal_id' => $bank->id, 'jenis' => 'pg', 'pertanyaan' => "<p>Soal {$i}</p>", 'opsi_json' => [['k' => 'A', 't' => 'satu'], ['k' => 'B', 't' => 'dua']], 'kunci_json' => 'B']);
    }

    return $bank;
}

/** Bank + rombel yang mempelajari mapelnya. @param  list<Kelas>  $kelas */
function bankUntuk(array $kelas, RumpunMapel $rumpun, string $kode, int $soal = 3): BankSoal
{
    $mapel = mapelRumpun($kelas[0]->unit, $rumpun, $kode);
    array_map(fn (Kelas $k) => MapelKelas::query()->create(['kelas_id' => $k->id, 'mapel_id' => $mapel->id, 'jam_per_minggu' => 2]), $kelas);

    return bankIsi($mapel, $soal);
}

/** @param  list<Kelas>  $kelas
 * @param  list<string>  $sesi jam pada 2026-12-15 */
function jadwalUji(BankSoal $bank, array $kelas, array $sesi = ['08:00'], array $ubah = [], ?Actor $actor = null): Ujian
{
    $id = jalankan(SimpanJadwal::class, $actor ?? Actor::system(), [
        'bank_soal_id' => $bank->id, 'judul' => "Ujian {$bank->nama}", 'jenis' => 'uh', 'kelas_ids' => array_map(fn (Kelas $k): int => $k->id, $kelas),
        'sesi' => array_map(fn (string $j): string => "2026-12-15 {$j}", $sesi), 'durasi_menit' => 60, 'batas_telat_menit' => 15, ...$ubah,
    ])->data['id'];

    return Ujian::query()->withoutGlobalScopes()->findOrFail($id);
}

function aktifkan(Ujian $ujian)
{
    return jalankan(UbahStatusJadwal::class, Actor::system(), ['ujian_id' => $ujian->id, 'status' => 'aktif']);
}

it('menolak sesi yang terlalu rapat dan bank kosong, menerima sesi bergiliran', function () {
    hariUji();
    $j = duaJalurUji();
    santriUji($j['tmi'], $j['biasa']);
    $bank = bankUntuk([$j['biasa']], RumpunMapel::KepesantrenanTmi, 'FIQ');
    $kosong = bankUntuk([$j['biasa']], RumpunMapel::KepesantrenanTmi, 'NHW', 0);

    expect(fn () => jadwalUji($bank, [$j['biasa']], ['08:00', '09:00']))->toThrow(ValidationException::class, 'Sesi 2')
        ->and(fn () => jadwalUji($bank, [$j['biasa']], ['06:00', '07:15', '08:30', '09:45', '11:00', '12:15', '13:30']))->toThrow(ValidationException::class)
        ->and(fn () => aktifkan(jadwalUji($kosong, [$j['biasa']])))->toThrow(ValidationException::class, 'kosong')
        ->and(fn () => aktifkan(jadwalUji($bank, [$j['biasa']], ubah: ['jumlah_soal_tampil' => 9])))->toThrow(ValidationException::class, 'melebihi');

    $u = jadwalUji($bank, [$j['biasa']], ['09:15', '08:00']);
    expect($u->sesi_json)->toBe(['2026-12-15 08:00:00', '2026-12-15 09:15:00'])
        ->and($u->selesai->format('H:i'))->toBe('10:30')
        ->and($u->max_pelanggaran)->toBe(3)
        ->and(JendelaSesi::keadaan($u))->toBe(KeadaanJadwal::Draft);

    expect(aktifkan($u)->data['total'])->toBe(1);
    $u->refresh();
    expect(JendelaSesi::keadaan($u))->toBe(KeadaanJadwal::Mendatang)
        ->and(JendelaSesi::keadaan($u, $u->mulai->copy()))->toBe(KeadaanJadwal::Berlangsung)
        ->and(JendelaSesi::keadaan($u, $u->selesai->copy()))->toBe(KeadaanJadwal::Selesai)
        // Jadwal aktif tidak bisa diubah diam-diam, dan Action CBT lama menolak jadwal mesin baru.
        ->and(fn () => jadwalUji($bank, [$j['biasa']], ubah: ['ujian_id' => $u->id]))->toThrow(ValidationException::class, 'draf')
        ->and(fn () => jalankan(TerbitkanUjian::class, Actor::system(), ['ujian_id' => $u->id]))->toThrow(ValidationException::class);
});

it('menjaga kemurnian rombel: bank pondok tidak masuk rombel formal', function () {
    hariUji();
    $j = duaJalurUji();
    $bank = bankUntuk([$j['biasa']], RumpunMapel::KepesantrenanTmi, 'FIQ');
    MapelKelas::query()->create(['kelas_id' => $j['formal']->id, 'mapel_id' => $bank->mapel_id, 'jam_per_minggu' => 2]);

    expect(fn () => jadwalUji($bank, [$j['formal']]))->toThrow(ValidationException::class)
        ->and(fn () => jadwalUji($bank, [$j['intensif']]))->toThrow(ValidationException::class, 'tidak mempelajari');
});

it('bentrok hanya bila sesi tumpang tindih, termasuk lintas rombel yang berbagi santri', function () {
    hariUji();
    $j = duaJalurUji();
    $ganda = santriUji($j['tmi'], $j['biasa']);
    $ganda->riwayatKelas()->create(['kelas_id' => $j['formal']->id, 'tahun_ajaran_id' => $j['formal']->tahun_ajaran_id, 'tipe_rombel' => 'formal', 'status' => 'aktif', 'mulai' => '2026-07-13']);
    $fikih = bankUntuk([$j['biasa']], RumpunMapel::KepesantrenanTmi, 'FIQ');
    $nahwu = bankUntuk([$j['biasa']], RumpunMapel::KepesantrenanTmi, 'NHW');
    $jaringan = bankUntuk([$j['formal']], RumpunMapel::KejuruanFormal, 'TKJ');

    aktifkan(jadwalUji($fikih, [$j['biasa']], ['08:00', '10:30'])); // 08.00–09.15 dan 10.30–11.45
    $selang = jadwalUji($nahwu, [$j['biasa']], ['09:15', '11:45']);
    $formal = jadwalUji($jaringan, [$j['formal']], ['09:00']);

    expect(aktifkan($selang)->isOk())->toBeTrue()
        ->and(fn () => aktifkan($formal))->toThrow(ValidationException::class, 'bentrok')
        ->and(aktifkan(jadwalUji($jaringan, [$j['formal']], ['13:00']))->isOk())->toBeTrue();
});

it('membagi sesi rata per ruang tanpa memindahkan yang sudah mulai', function () {
    hariUji();
    $j = duaJalurUji();
    $ruang = Ruang::query()->create(['kode' => 'A', 'nama' => 'Ruang A']);
    $j['biasa']->update(['ruang_id' => $ruang->id]);
    $kedua = kelasUji($j['tmi'], $j['biasa']->tahunAjaran, '4 TMI B', 4);

    foreach (range(1, 5) as $i) {
        santriUji($j['tmi'], $j['biasa']);
        santriUji($j['tmi'], $kedua);
    }

    $u = jadwalUji(bankUntuk([$j['biasa'], $kedua], RumpunMapel::KepesantrenanTmi, 'FIQ'), [$j['biasa'], $kedua], ['08:00', '09:15']);
    aktifkan($u);
    $sebar = fn (?int $r): array => UjianPeserta::query()->where('ujian_id', $u->id)->where('ruang_id', $r)->selectRaw('sesi_ke, count(*) n')->groupBy('sesi_ke')->orderBy('sesi_ke')->pluck('n', 'sesi_ke')->all();
    expect($sebar($ruang->id))->toBe([1 => 3, 2 => 2])->and($sebar(null))->toBe([1 => 3, 2 => 2]);

    // Dua peserta sesi 1 sudah mulai: tetap di sesi 1 walau dipindah massal atau dibagi ulang.
    $mulai = UjianPeserta::query()->where('ujian_id', $u->id)->where('ruang_id', $ruang->id)->where('sesi_ke', 1)->limit(2)->get();
    $mulai->each->update(['status' => StatusPeserta::Mengerjakan, 'mulai_pada' => now()]);
    $h = jalankan(BagiSesi::class, Actor::system(), ['ujian_id' => $u->id, 'peserta_ids' => UjianPeserta::query()->where('ujian_id', $u->id)->pluck('id')->all(), 'sesi_ke' => 2]);
    expect($h->data)->toBe(['dipindah' => 8, 'tetap' => 2]);
    jalankan(BagiSesi::class, Actor::system(), ['ujian_id' => $u->id]);
    expect($sebar($ruang->id))->toBe([1 => 3, 2 => 2])
        ->and($mulai->every(fn (UjianPeserta $p): bool => $p->refresh()->sesi_ke === 1))->toBeTrue()
        ->and(fn () => jalankan(UbahStatusJadwal::class, Actor::system(), ['ujian_id' => $u->id, 'status' => 'draft']))->toThrow(ValidationException::class, 'mulai');
});

it('jadwal event mematuhi moda, tanggal, hari Minggu, dan menautkan kartu peserta', function () {
    hariUji();
    $j = duaJalurUji();
    santriUji($j['tmi'], $j['biasa']);
    $bank = bankUntuk([$j['biasa'], $j['intensif']], RumpunMapel::KepesantrenanTmi, 'FIQ');
    $event = fn (string $moda): int => jalankan(SimpanEvent::class, Actor::system(), [
        'unit_id' => $j['tmi']->id, 'tahun_ajaran_id' => $j['biasa']->tahun_ajaran_id, 'semester' => 1, 'jenis_ujian' => 'PAS', 'nama' => "PAS {$moda}", 'moda_utama' => $moda,
        'jalur' => 'pondok_tmi', 'tanggal_mulai' => '2026-12-14', 'tanggal_selesai' => '2026-12-20', 'kelas_ids' => [$j['biasa']->id],
    ])->data['id'];
    [$cbt, $lisan] = [$event('cbt'), $event('lisan')];
    $buat = fn (array $ubah) => jadwalUji($bank, [$j['biasa']], ubah: ['ujian_event_id' => $cbt, 'jenis' => null, ...$ubah]);

    expect(fn () => $buat(['ujian_event_id' => $lisan]))->toThrow(ValidationException::class, 'bermoda')
        ->and(fn () => $buat(['sesi' => ['2026-12-22 08:00']]))->toThrow(ValidationException::class, 'di luar tanggal')
        ->and(fn () => $buat(['sesi' => ['2026-12-20 08:00']]))->toThrow(ValidationException::class, 'Minggu')
        ->and(fn () => $buat(['kelas_ids' => [$j['intensif']->id]]))->toThrow(ValidationException::class, 'bukan rombel peserta');

    $u = $buat([]);
    expect($u->jenis->value)->toBe('pas')
        ->and(aktifkan($u)->warnings[0])->toContain('belum terdaftar');
    jalankan(DaftarkanPesertaEvent::class, Actor::system(), ['ujian_event_id' => $cbt]);
    expect(aktifkan($u)->warnings)->toBe([])
        ->and($u->peserta()->first()->pesertaEvent->no_peserta)->toBe('PAS26271-0001');
});

it('pengawas hanya memantau ruang tugasnya, dan hanya pengampu yang mengelola jadwal', function () {
    hariUji();
    $unit = unit();
    $guru = ustadzUji($unit, 'Pengampu');
    $pengawas = ustadzUji($unit, 'Pengawas');
    $kelas = kelasUji($unit);
    [$a, $b] = [Ruang::query()->create(['kode' => 'A', 'nama' => 'Ruang A']), Ruang::query()->create(['kode' => 'B', 'nama' => 'Ruang B'])];
    $kelas->update(['ruang_id' => $a->id]);
    santriUji($unit, $kelas);
    $bank = bankIsi(mapelKelasUji($kelas, $guru)->mapel);
    $u = jadwalUji($bank, [$kelas], actor: Actor::fromUser($guru->user));
    aktifkan($u);
    $tugas = fn (array $isi, $oleh = null) => jalankan(TugaskanPengawas::class, $oleh ?? $guru->user, ['ujian_id' => $u->id, 'pengawas' => $isi]);

    expect(fn () => $tugas([], $pengawas->user))->toThrow(AuthorizationException::class)
        ->and(fn () => $tugas([['pegawai_id' => $pengawas->id, 'ruang_id' => $b->id]]))->toThrow(ValidationException::class, 'tidak dipakai')
        ->and(AksesPantau::ruang(Actor::fromUser($pengawas->user), $u))->toBe([])
        ->and(AksesPantau::boleh(Actor::fromUser($pengawas->user), $u))->toBeFalse();

    $tugas([['pegawai_id' => $pengawas->id, 'ruang_id' => $a->id]]);
    $p = Actor::fromUser($pengawas->user);
    expect(AksesPantau::ruang($p, $u))->toBe([$a->id])
        ->and(AksesPantau::boleh($p, $u, $a->id))->toBeTrue()
        ->and(AksesPantau::boleh($p, $u, $b->id))->toBeFalse()
        ->and(AksesPantau::ruang(Actor::fromUser($guru->user), $u))->toBeNull()
        ->and(AksesPantau::ruang(Actor::fromUser(pengguna('admin_unit', [$unit])), $u))->toBeNull()
        ->and(AksesPantau::ruang(Actor::fromUser(pengguna('admin_unit', [unit('SMK', 'smk')])), $u))->toBe([]);
    $tugas([['pegawai_id' => $pengawas->id, 'ruang_id' => null]]);
    expect(AksesPantau::ruang($p, $u))->toBeNull();
});

it('menduplikat sebagai draf dan mengarsipkan hanya draf yang belum dikerjakan', function () {
    hariUji();
    $j = duaJalurUji();
    santriUji($j['tmi'], $j['biasa']);
    $u = jadwalUji(bankUntuk([$j['biasa']], RumpunMapel::KepesantrenanTmi, 'FIQ'), [$j['biasa']]);
    aktifkan($u);
    $id = jalankan(DuplikatJadwal::class, Actor::system(), ['ujian_id' => $u->id, 'judul' => 'Susulan'])->data['id'];
    $salinan = Ujian::query()->withoutGlobalScopes()->findOrFail($id);

    expect($salinan->status->value)->toBe('draft')->and($salinan->peserta()->count())->toBe(0)->and($salinan->kelas()->count())->toBe(1)
        ->and(fn () => jalankan(HapusJadwal::class, Actor::system(), ['ujian_id' => $u->id]))->toThrow(ValidationException::class);
    jalankan(HapusJadwal::class, Actor::system(), ['ujian_id' => $id]);
    expect($salinan->refresh()->trashed())->toBeTrue();
});

it('layar jadwal: buat, aktifkan, dan daftar terpisah dari ujian lama', function () {
    hariUji();
    $unit = unit();
    $guru = ustadzUji($unit, 'Pengampu');
    $kelas = kelasUji($unit);
    santriUji($unit, $kelas, ['nama' => 'Peserta Satu']);
    $bank = bankIsi(mapelKelasUji($kelas, $guru)->mapel);
    masukSebagai($guru->user);

    Livewire::test(CreateJadwalCbt::class)
        ->fillForm(['bank_soal_id' => $bank->id, 'jenis' => 'uh', 'judul' => 'Kuis Fikih', 'durasi_menit' => 45, 'batas_telat_menit' => 10])
        ->fillForm(['kelas_ids' => [$kelas->id], 'sesi' => [['mulai' => '2026-12-15 08:00']]])
        ->call('create')->assertHasNoFormErrors();
    $u = Ujian::query()->whereNotNull('bank_soal_id')->sole();

    Livewire::test(KelolaJadwalCbt::class, ['record' => $u->id])->callAction('aktifkan')->assertSee('Peserta Satu')->assertSee('Mendatang');
    Livewire::test(ListJadwalCbt::class)->assertCanSeeTableRecords([$u]);
    Livewire::test(ListUjian::class)->assertCanNotSeeTableRecords([$u]);
    $this->get(JadwalCbtResource::getUrl('kelola', ['record' => $u]))->assertOk();

    masukSebagai(ustadzUji($unit, 'Lain')->user);
    $this->get(JadwalCbtResource::getUrl('kelola', ['record' => $u]))->assertNotFound();
});
