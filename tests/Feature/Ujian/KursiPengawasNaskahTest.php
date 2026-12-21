<?php

use App\Actions\Ujian\AturNaskah;
use App\Actions\Ujian\AturRuangEvent;
use App\Actions\Ujian\CatatAmplop;
use App\Actions\Ujian\CatatPenggandaan;
use App\Actions\Ujian\DaftarkanPesertaEvent;
use App\Actions\Ujian\GantiPengawas;
use App\Actions\Ujian\KirimNaskah;
use App\Actions\Ujian\SiapkanAmplop;
use App\Actions\Ujian\SimpanJadwalTulis;
use App\Actions\Ujian\SimpanPengawas;
use App\Actions\Ujian\SusunPengawasOtomatis;
use App\Actions\Ujian\TelaahNaskah;
use App\Actions\Ujian\TempatkanPeserta;
use App\Actions\Ujian\TukarKursi;
use App\Agent\Actor;
use App\Agent\Channel;
use App\Agent\Risk;
use App\Enums\RumpunMapel;
use App\Filament\Pages\NaskahSaya;
use App\Filament\Resources\UjianEvent\Pages\KursiEvent;
use App\Filament\Resources\UjianEvent\Pages\NaskahEvent;
use App\Filament\Resources\UjianEvent\Pages\PengawasEvent;
use App\Models\AuditLog;
use App\Models\MapelKelas;
use App\Models\Pegawai;
use App\Models\Ruang;
use App\Models\UjianAmplop;
use App\Models\UjianEvent;
use App\Models\UjianEventPeserta;
use App\Models\UjianNaskah;
use App\Models\UjianRuangEvent;
use App\Models\UjianSesiPengawas;
use App\Models\UjianTulisHasil;
use App\Models\UjianTulisJadwal;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/* Tahap 12C-2 (4/11): Smart Seating, pengawas, naskah, dan amplop. */

/** @return array{j: array, event: UjianEvent, ruang: list<Ruang>, jadwal: UjianTulisJadwal, pengampu: Pegawai} */
function eventSiapUji(array $jk = ['L', 'P', 'L', 'P'], bool $pisah = true): array
{
    hariUji();
    $j = duaJalurUji();

    foreach ($jk as $x) {
        santriUji($j['tmi'], $j['biasa'], ['jk' => $x]);
    }

    $event = eventTulisUji($j, ['pisah_jk' => $pisah]);
    $pengampu = ustadzUji($j['tmi'], 'Ustadz Pengampu');
    $mapel = mapelRumpun($j['tmi'], RumpunMapel::KepesantrenanTmi, 'FQH');
    MapelKelas::query()->create(['kelas_id' => $j['biasa']->id, 'mapel_id' => $mapel->id, 'pegawai_id' => $pengampu->id, 'jam_per_minggu' => 2]);
    $ruang = [Ruang::query()->create(['kode' => 'R1', 'nama' => 'Ruang 1']), Ruang::query()->create(['kode' => 'R2', 'nama' => 'Ruang 2'])];
    jalankan(DaftarkanPesertaEvent::class, Actor::system(), ['ujian_event_id' => $event->id]);
    jalankan(AturRuangEvent::class, Actor::system(), ['ujian_event_id' => $event->id, 'ruang' => [
        ['ruang_id' => $ruang[0]->id, 'baris' => 1, 'kolom' => 2], ['ruang_id' => $ruang[1]->id, 'baris' => 1, 'kolom' => 2],
    ]]);
    $id = jalankan(SimpanJadwalTulis::class, Actor::system(), ['ujian_event_id' => $event->id, 'mapel_id' => $mapel->id, 'tingkat' => 4, 'tanggal' => '2026-12-15', 'sesi_ke' => 1])->data['id'];

    return ['j' => $j, 'event' => $event, 'ruang' => $ruang, 'jadwal' => UjianTulisJadwal::query()->findOrFail($id), 'pengampu' => $pengampu];
}

it('membagi ruang L/P otomatis lalu menolak tukar kursi lintas jenis kelamin', function () {
    ['event' => $event, 'ruang' => $ruang] = eventSiapUji();

    expect(jalankan(TempatkanPeserta::class, Actor::system(), ['ujian_event_id' => $event->id])->data)->toBe(['ditempatkan' => 4, 'belum' => 0]);
    $label = UjianRuangEvent::query()->where('ujian_event_id', $event->id)->get()->mapWithKeys(fn ($r) => [$r->ruang_id => $r->jk_khusus->value]);
    expect($label->sort()->values()->all())->toBe(['L', 'P']);

    foreach (UjianEventPeserta::query()->with('santri')->get() as $p) {
        expect($label[$p->ruang_id])->toBe($p->santri->jk->value);
    }

    $putra = UjianEventPeserta::query()->whereHas('santri', fn ($q) => $q->where('jk', 'L'))->orderBy('id')->get();
    $ruangPutri = $label->search('P');
    expect(fn () => jalankan(TukarKursi::class, Actor::system(), ['ujian_event_id' => $event->id, 'peserta_id' => $putra[0]->id, 'ruang_id' => $ruangPutri, 'kursi' => 1]))
        ->toThrow(ValidationException::class, 'khusus');

    [$a, $b] = [$putra[0]->kursi, $putra[1]->kursi];
    jalankan(TukarKursi::class, Actor::system(), ['ujian_event_id' => $event->id, 'peserta_id' => $putra[0]->id, 'ruang_id' => $putra[1]->ruang_id, 'kursi' => $b]);
    expect([$putra[0]->refresh()->kursi, $putra[1]->refresh()->kursi])->toBe([$b, $a]);
});

it('membagi pengawas tanpa pengampu mapel di ruangnya, lalu mengganti dari cadangan dengan alasan', function () {
    ['j' => $j, 'event' => $event, 'pengampu' => $pengampu] = eventSiapUji();
    jalankan(TempatkanPeserta::class, Actor::system(), ['ujian_event_id' => $event->id]);
    $lain = [ustadzUji($j['tmi'], 'Ustadz A'), ustadzUji($j['tmi'], 'Ustadz B'), ustadzUji($j['tmi'], 'Ustadz C')];

    $pratinjau = jalankan(SusunPengawasOtomatis::class, Actor::system(), ['ujian_event_id' => $event->id], dryRun: true);
    expect($pratinjau->data['ditugaskan'])->toBe(3)->and(UjianSesiPengawas::query()->count())->toBe(0);

    $hasil = jalankan(SusunPengawasOtomatis::class, Actor::system(), ['ujian_event_id' => $event->id]);
    $ruangan = UjianSesiPengawas::query()->whereNotNull('ujian_ruang_sesi_id')->get();
    $cadangan = UjianSesiPengawas::query()->whereNull('ujian_ruang_sesi_id')->sole();
    expect($hasil->data['kurang'])->toBe([])->and($ruangan)->toHaveCount(2)
        ->and($ruangan->pluck('pegawai_id'))->not->toContain($pengampu->id)
        ->and($hasil->data['selisih_beban'])->toBeLessThanOrEqual(2);

    $ganti = jalankan(GantiPengawas::class, Actor::system(), ['ujian_sesi_pengawas_id' => $ruangan[0]->id, 'pegawai_id' => $cadangan->pegawai_id, 'alasan' => 'Sakit']);
    expect($ganti->data['dari_cadangan'])->toBeTrue()
        ->and($ruangan[0]->refresh()->status)->toBe('diganti')
        ->and($cadangan->refresh()->only(['ujian_ruang_sesi_id', 'menggantikan_id']))->toBe(['ujian_ruang_sesi_id' => $ruangan[0]->ujian_ruang_sesi_id, 'menggantikan_id' => $ruangan[0]->id])
        ->and(AuditLog::query()->where('action', 'ujian.ganti_pengawas')->value('risk'))->toBe(Risk::R2);

    // Isi manual: pengampu boleh dipasang (peringatan radar, bukan larangan), dan dikunci.
    $rs = $ruangan[1]->ujian_ruang_sesi_id;
    jalankan(SimpanPengawas::class, Actor::system(), ['ujian_event_id' => $event->id, 'tanggal' => '2026-12-15', 'sesi_ke' => 1, 'ujian_ruang_sesi_id' => $rs, 'pegawai_ids' => [$lain[2]->id === $ruangan[1]->pegawai_id ? $lain[1]->id : $lain[2]->id]]);
    expect(UjianSesiPengawas::query()->where('ujian_ruang_sesi_id', $rs)->where('status', 'bertugas')->sole()->dikunci)->toBeTrue();
});

it('menjalankan alur naskah: kirim oleh pengampu, telaah orang lain, gandakan, dan unduh lewat URL bertanda tangan', function () {
    Storage::fake('local');
    ['j' => $j, 'event' => $event, 'jadwal' => $jadwal, 'pengampu' => $pengampu] = eventSiapUji();
    $penelaah = pengguna('wakil_kurikulum', [$j['tmi']]);
    $orangLain = ustadzUji($j['tmi'], 'Ustadz Lain');
    $kirim = function (Pegawai $p) use ($jadwal) {
        $path = UploadedFile::fake()->create('soal.pdf', 40, 'application/pdf')->store(KirimNaskah::SEMENTARA, 'local');

        return jalankan(KirimNaskah::class, Actor::fromUser($p->user, Channel::Web), ['ujian_tulis_jadwal_id' => $jadwal->id, 'berkas' => $path, 'kunci_pg' => '1A 2c 3:B']);
    };

    expect(fn () => $kirim($orangLain))->toThrow(AuthorizationException::class);
    expect($kirim($pengampu)->data['versi'])->toBe(1);
    $naskah = UjianNaskah::query()->sole();
    expect($naskah->status->value)->toBe('dikirim')->and($naskah->pembuat_id)->toBe($pengampu->id)
        ->and($naskah->kunci_pg)->toBe([1 => 'A', 2 => 'C', 3 => 'B'])
        ->and($naskah->toArray())->not->toHaveKey('kunci_pg')
        ->and(Storage::disk('local')->exists($naskah->berkas[0]['path']))->toBeTrue()
        ->and(Storage::disk('local')->files(KirimNaskah::SEMENTARA))->toHaveCount(1); // sisa unggahan yang ditolak (orang lain)

    expect(fn () => jalankan(TelaahNaskah::class, Actor::fromUser($pengampu->user, Channel::Web), ['ujian_naskah_id' => $naskah->id, 'keputusan' => 'setujui']))
        ->toThrow(AuthorizationException::class);
    expect(fn () => jalankan(TelaahNaskah::class, Actor::fromUser($penelaah, Channel::Web), ['ujian_naskah_id' => $naskah->id, 'keputusan' => 'revisi']))
        ->toThrow(ValidationException::class);
    jalankan(TelaahNaskah::class, Actor::fromUser($penelaah, Channel::Web), ['ujian_naskah_id' => $naskah->id, 'keputusan' => 'revisi', 'catatan' => 'Soal 3 ambigu']);
    expect($kirim($pengampu)->data['versi'])->toBe(2);
    jalankan(TelaahNaskah::class, Actor::fromUser($penelaah, Channel::Web), ['ujian_naskah_id' => $naskah->id, 'keputusan' => 'setujui']);
    expect(fn () => $kirim($pengampu))->toThrow(ValidationException::class, 'Disetujui');

    jalankan(CatatPenggandaan::class, Actor::system(), ['ujian_naskah_id' => $naskah->id]);
    expect($naskah->refresh()->only(['jumlah_cetak']))->toBe(['jumlah_cetak' => 6])->and($naskah->status->value)->toBe('digandakan');

    masukSebagai($pengampu->user);
    $this->get($naskah->urlUnduh())->assertOk()->assertDownload();
    $this->get(route('filament.admin.ujian.naskah', ['naskah' => $naskah->id, 'versi' => 2]))->assertForbidden();
    expect(AuditLog::query()->where('action', 'ujian.catat_cetak_ujian')->latest('id')->value('after'))->toMatchArray(['jenis' => 'naskah', 'format' => 'pdf']);

    masukSebagai($orangLain->user);
    $this->get($naskah->urlUnduh())->assertForbidden();
});

it('menyiapkan amplop per ruang dan mencatat rantainya berurutan, idempoten, dengan selisih LJK', function () {
    ['event' => $event, 'jadwal' => $jadwal] = eventSiapUji();
    jalankan(TempatkanPeserta::class, Actor::system(), ['ujian_event_id' => $event->id]);

    expect(jalankan(SiapkanAmplop::class, Actor::system(), ['ujian_event_id' => $event->id])->data)->toMatchArray(['baru' => 2]);
    $amplop = UjianAmplop::query()->orderBy('id')->first();
    expect($amplop->jumlah_naskah)->toBe(2)->and($amplop->log()->count())->toBe(1)->and(strlen($amplop->kode))->toBe(16);

    expect(fn () => jalankan(CatatAmplop::class, Actor::system(), ['kode' => $amplop->kode, 'kejadian' => 'dibuka']))->toThrow(ValidationException::class, 'Diambil');
    $uuid = (string) Str::uuid();
    jalankan(CatatAmplop::class, Actor::system(), ['kode' => strtolower($amplop->kode), 'kejadian' => 'diambil', 'klien_uuid' => $uuid]);
    expect(jalankan(CatatAmplop::class, Actor::system(), ['kode' => $amplop->kode, 'kejadian' => 'diambil', 'klien_uuid' => $uuid])->data['ulang'])->toBeTrue();
    jalankan(CatatAmplop::class, Actor::system(), ['ujian_amplop_id' => $amplop->id, 'kejadian' => 'dibuka']);

    $hadir = UjianEventPeserta::query()->where('ruang_id', $amplop->ruangSesi->ruang_id)->first();
    UjianTulisHasil::query()->create(['ujian_tulis_jadwal_id' => $jadwal->id, 'ujian_event_peserta_id' => $hadir->id, 'kehadiran' => 'hadir']);
    $hasil = jalankan(CatatAmplop::class, Actor::system(), ['ujian_amplop_id' => $amplop->id, 'kejadian' => 'dikembalikan', 'jumlah_ljk' => 2]);
    expect($hasil->data['selisih'])->toBe(1)->and($hasil->warnings)->not->toBe([])
        ->and($amplop->refresh()->posisi->value)->toBe('dikembalikan')->and($amplop->log()->count())->toBe(4);
});

it('menampilkan layar kursi, pengawas, naskah, dan naskah saya', function () {
    ['j' => $j, 'event' => $event, 'jadwal' => $jadwal, 'pengampu' => $pengampu] = eventSiapUji();
    jalankan(TempatkanPeserta::class, Actor::system(), ['ujian_event_id' => $event->id]);
    jalankan(AturNaskah::class, Actor::system(), ['ujian_tulis_jadwal_id' => $jadwal->id, 'tenggat' => '2026-12-10']);
    masukSebagai(pengguna('admin_unit', [$j['tmi']]));

    Livewire::test(KursiEvent::class, ['record' => $event->id])->assertOk()->assertSee('Ruang 1')->assertSee('otomatis');
    Livewire::test(PengawasEvent::class, ['record' => $event->id])->assertOk()->callAction('susun', ['ulang' => true])->assertSee('Pratinjau pembagian pengawas');
    Livewire::test(NaskahEvent::class, ['record' => $event->id])->assertOk()->assertSee('Mapel FQH')->assertSee('Ustadz Pengampu')->callAction('amplop')->assertSee('Ruang 1');
    expect(UjianAmplop::query()->count())->toBe(2);

    masukSebagai($pengampu->user);
    Livewire::test(NaskahSaya::class)->assertOk()->assertSee('Mapel FQH')->assertSee('Kirim berkas');
});
