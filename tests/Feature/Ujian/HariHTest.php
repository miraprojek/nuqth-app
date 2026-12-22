<?php

use App\Actions\Ujian\CatatHadirPengawas;
use App\Actions\Ujian\CatatInsiden;
use App\Actions\Ujian\CatatPresensiTulis;
use App\Actions\Ujian\FinalkanBeritaAcara;
use App\Actions\Ujian\JadwalkanSusulan;
use App\Actions\Ujian\SiapkanAmplop;
use App\Actions\Ujian\SimpanBeritaAcara;
use App\Actions\Ujian\SimpanPengawas;
use App\Actions\Ujian\TempatkanPeserta;
use App\Agent\Actor;
use App\Agent\Channel;
use App\Agent\Risk;
use App\Enums\StatusKelayakan;
use App\Filament\Resources\UjianEvent\Pages\HariHEvent;
use App\Models\AuditLog;
use App\Models\Pegawai;
use App\Models\UjianAmplop;
use App\Models\UjianEventPeserta;
use App\Models\UjianRuangSesi;
use App\Models\UjianSesiPengawas;
use App\Models\UjianTulisHasil;
use App\Support\Ujian\QrPeserta;
use App\Support\Ujian\TataTulis;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/* Tahap 12C-2 (5/11): presensi, Mode Pengawas, berita acara, insiden, susulan. */

const PNG_1X1 = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

/** @return array{0: array, 1: UjianRuangSesi, 2: Pegawai, 3: UjianRuangSesi} event siap + ruang-sesi pertama berpengawas */
function hariHUji(): array
{
    $s = eventSiapUji();
    jalankan(TempatkanPeserta::class, Actor::system(), ['ujian_event_id' => $s['event']->id]);
    [$rs, $lain] = TataTulis::sinkronRuangSesi($s['event'])->sortBy('ruang_id')->values()->all();
    $pengawas = ustadzUji($s['j']['tmi'], 'Ustadz Pengawas');
    jalankan(SimpanPengawas::class, Actor::system(), ['ujian_event_id' => $s['event']->id, 'tanggal' => '2026-12-15', 'sesi_ke' => 1, 'ujian_ruang_sesi_id' => $rs->id, 'pegawai_ids' => [$pengawas->id]]);

    return [$s, $rs, $pengawas, $lain];
}

function entriUji(array $isi): array
{
    return ['klien_uuid' => (string) Str::uuid(), ...$isi];
}

afterEach(fn () => Carbon::setTestNow());

it('mencatat presensi QR & manual secara idempoten, terlambat, dan menolak QR palsu, salah ruang, atau ditangguhkan', function () {
    [, $rs, $pengawas, $lain] = hariHUji();
    $aku = Actor::fromUser($pengawas->user, Channel::Web);
    $di = UjianEventPeserta::query()->where('ruang_id', $rs->ruang_id)->orderBy('id')->get();
    $luar = UjianEventPeserta::query()->where('ruang_id', $lain->ruang_id)->first();
    Carbon::setTestNow($rs->mulai->copy()->addMinutes(5));

    $e1 = entriUji(['qr' => QrPeserta::url($di[0])]);
    $h = jalankan(CatatPresensiTulis::class, $aku, ['ujian_ruang_sesi_id' => $rs->id, 'entri' => [
        $e1, entriUji(['qr' => 'ABCDEFGHIJKLMNOPQRSTUVWX.0123456789abcdef01234567']), entriUji(['peserta_id' => $luar->id, 'kehadiran' => 'hadir']),
    ]])->data;
    expect(array_column($h['hasil'], 'ok'))->toBe([true, false, false])
        ->and($h['hasil'][0]['kehadiran'])->toBe('hadir')
        ->and($h['hasil'][1]['pesan'])->toContain('QR tidak sah')
        ->and($h['hasil'][2]['pesan'])->toContain('bukan di ruang');

    // Kiriman ulang antrean dengan UUID yang sama tidak menggandakan; pindai ulang kartu tidak mengubah jam hadir.
    $ulang = jalankan(CatatPresensiTulis::class, $aku, ['ujian_ruang_sesi_id' => $rs->id, 'entri' => [$e1, entriUji(['qr' => QrPeserta::token($di[0])])]])->data;
    expect(array_column($ulang['hasil'], 'ulang'))->toBe([true, true])->and(UjianTulisHasil::query()->count())->toBe(1);

    Carbon::setTestNow($rs->mulai->copy()->addMinutes(20));
    $di[1]->forceFill(['status_kelayakan' => StatusKelayakan::Ditangguhkan])->save();
    expect(jalankan(CatatPresensiTulis::class, $aku, ['ujian_ruang_sesi_id' => $rs->id, 'entri' => [entriUji(['qr' => QrPeserta::token($di[1])])]])->data['hasil'][0]['pesan'])->toContain('ditangguhkan');
    $di[1]->forceFill(['status_kelayakan' => StatusKelayakan::Layak])->save();
    expect(jalankan(CatatPresensiTulis::class, $aku, ['ujian_ruang_sesi_id' => $rs->id, 'entri' => [entriUji(['qr' => QrPeserta::token($di[1])])]])->data['hasil'][0]['kehadiran'])->toBe('terlambat');

    // Pengawas di luar jendela waktu ditolak; pengawas ruang lain tidak berwenang.
    Carbon::setTestNow($rs->mulai->copy()->subHours(2));
    expect(fn () => jalankan(CatatPresensiTulis::class, $aku, ['ujian_ruang_sesi_id' => $rs->id, 'entri' => [entriUji(['peserta_id' => $di[0]->id, 'kehadiran' => 'izin'])]]))
        ->toThrow(ValidationException::class, 'jendela waktu');
    expect(fn () => jalankan(CatatPresensiTulis::class, $aku, ['ujian_ruang_sesi_id' => $lain->id, 'entri' => [entriUji(['peserta_id' => $luar->id])]]))
        ->toThrow(AuthorizationException::class);
});

it('check-in pengawas hanya untuk dirinya dalam jendela sesi', function () {
    [$s, $rs, $pengawas] = hariHUji();
    $tugas = UjianSesiPengawas::query()->where('pegawai_id', $pengawas->id)->sole();
    $orang = ustadzUji($s['j']['tmi'], 'Ustadz Lain');

    expect(fn () => jalankan(CatatHadirPengawas::class, Actor::fromUser($orang->user, Channel::Web), ['ujian_sesi_pengawas_id' => $tugas->id]))->toThrow(AuthorizationException::class);
    Carbon::setTestNow($rs->mulai->copy()->subHours(3));
    expect(fn () => jalankan(CatatHadirPengawas::class, Actor::fromUser($pengawas->user, Channel::Web), ['ujian_sesi_pengawas_id' => $tugas->id]))->toThrow(ValidationException::class, 'Check-in');
    Carbon::setTestNow($rs->mulai->copy()->subMinutes(20));
    jalankan(CatatHadirPengawas::class, Actor::fromUser($pengawas->user, Channel::Web), ['ujian_sesi_pengawas_id' => $tugas->id]);
    expect($tugas->refresh()->hadir_pada->eq(Carbon::now()))->toBeTrue();
});

it('berita acara butuh tanda tangan PNG sah, final mencatat sisa alpa dan mengunci presensi', function () {
    Storage::fake('local');
    [, $rs, $pengawas] = hariHUji();
    $aku = Actor::fromUser($pengawas->user, Channel::Web);
    Carbon::setTestNow($rs->mulai->copy()->addMinutes(3));
    $di = UjianEventPeserta::query()->where('ruang_id', $rs->ruang_id)->orderBy('id')->first();
    jalankan(CatatPresensiTulis::class, $aku, ['ujian_ruang_sesi_id' => $rs->id, 'entri' => [entriUji(['peserta_id' => $di->id])]]);

    expect(fn () => jalankan(FinalkanBeritaAcara::class, $aku, ['ujian_ruang_sesi_id' => $rs->id]))->toThrow(ValidationException::class, 'tanda tangan');
    expect(fn () => jalankan(SimpanBeritaAcara::class, $aku, ['ujian_ruang_sesi_id' => $rs->id, 'ttd' => 'data:image/png;base64,'.base64_encode('<svg>bukan png</svg>')]))
        ->toThrow(ValidationException::class, 'Tanda tangan tidak sah');
    jalankan(SimpanBeritaAcara::class, $aku, ['ujian_ruang_sesi_id' => $rs->id, 'catatan' => 'Lancar', 'ttd' => PNG_1X1]);
    expect(Storage::disk('local')->exists($rs->refresh()->ttd_path))->toBeTrue()->and($rs->berita_acara['catatan'])->toBe('Lancar');

    $h = jalankan(FinalkanBeritaAcara::class, $aku, ['ujian_ruang_sesi_id' => $rs->id])->data;
    expect($h['alpa_otomatis'])->toBe(1)->and($h['rekap'])->toMatchArray(['total' => 2, 'hadir' => 1, 'absen' => 1, 'belum' => 0])
        ->and(AuditLog::query()->where('action', 'ujian.finalkan_berita_acara')->value('risk'))->toBe(Risk::R2);
    expect(fn () => jalankan(CatatPresensiTulis::class, $aku, ['ujian_ruang_sesi_id' => $rs->id, 'entri' => [entriUji(['peserta_id' => $di->id, 'kehadiran' => 'sakit'])]]))
        ->toThrow(ValidationException::class, 'final');
    expect(fn () => jalankan(SimpanBeritaAcara::class, $aku, ['ujian_ruang_sesi_id' => $rs->id, 'catatan' => 'ubah']))->toThrow(ValidationException::class, 'final');
});

it('Mode Pengawas: tamu dialihkan, pengawas lain 403, antrean JSON mencatat presensi dan amplop tanpa ganda', function () {
    [$s, $rs, $pengawas] = hariHUji();
    jalankan(SiapkanAmplop::class, Actor::system(), ['ujian_event_id' => $s['event']->id]);
    $amplop = UjianAmplop::query()->where('ujian_ruang_sesi_id', $rs->id)->sole();
    $s['event']->forceFill(['status' => 'persiapan'])->save(); // tugas event draf belum ditampilkan
    $di = UjianEventPeserta::query()->where('ruang_id', $rs->ruang_id)->with('santri')->orderBy('id')->get();
    Carbon::setTestNow($rs->mulai->copy()->addMinutes(2));

    $this->get(route('tugas-ujian.ruang', $rs->id))->assertRedirect(route('filament.admin.auth.login'));

    masukSebagai(ustadzUji($s['j']['tmi'], 'Ustadz Lain')->user);
    $this->get(route('tugas-ujian.ruang', $rs->id))->assertForbidden();
    $this->postJson(route('tugas-ujian.antrean', $rs->id), ['presensi' => [entriUji(['peserta_id' => $di[0]->id])]])->assertForbidden();

    masukSebagai($pengawas->user);
    $this->get(route('tugas-ujian.daftar'))->assertOk()->assertSee('Ruang 1')->assertSee('Buka Mode Pengawas');
    $this->get(route('tugas-ujian.ruang', $rs->id))->assertOk()->assertSee($di[0]->santri->nama)->assertSee('Pindai QR kartu');

    $paket = ['presensi' => [entriUji(['qr' => QrPeserta::token($di[0])]), entriUji(['peserta_id' => $di[1]->id, 'kehadiran' => 'sakit'])], 'amplop' => [entriUji(['kode' => $amplop->kode, 'kejadian' => 'diambil'])]];
    $this->postJson(route('tugas-ujian.antrean', $rs->id), $paket)->assertOk()
        ->assertJsonPath('presensi.0.kehadiran', 'hadir')->assertJsonPath('presensi.1.kehadiran', 'sakit')->assertJsonPath('amplop.0.ok', true);
    $this->postJson(route('tugas-ujian.antrean', $rs->id), $paket)->assertOk()->assertJsonPath('presensi.0.ulang', true)->assertJsonPath('amplop.0.ok', true);
    expect(UjianTulisHasil::query()->count())->toBe(2)->and($amplop->refresh()->log()->count())->toBe(2);
});

it('Command Center menampilkan ruang, dan susulan dijadwalkan lalu diselesaikan; insiden dicatat', function () {
    [$s, $rs, $pengawas] = hariHUji();
    $di = UjianEventPeserta::query()->where('ruang_id', $rs->ruang_id)->orderBy('id')->first();
    jalankan(CatatPresensiTulis::class, Actor::system(), ['ujian_ruang_sesi_id' => $rs->id, 'entri' => [entriUji(['peserta_id' => $di->id, 'kehadiran' => 'izin'])]]);
    $hasil = UjianTulisHasil::query()->sole();

    jalankan(JadwalkanSusulan::class, Actor::system(), ['ujian_tulis_hasil_id' => $hasil->id, 'status' => 'dijadwalkan', 'mulai' => '2026-12-21 08:00', 'selesai' => '2026-12-21 09:30', 'ruang_id' => $rs->ruang_id, 'pegawai_id' => $pengawas->id]);
    jalankan(JadwalkanSusulan::class, Actor::system(), ['ujian_tulis_hasil_id' => $hasil->id, 'status' => 'selesai']);
    expect($hasil->refresh()->only(['susulan_status']))->toBe(['susulan_status' => 'selesai'])->and($hasil->kehadiran->value)->toBe('hadir');
    expect(fn () => jalankan(JadwalkanSusulan::class, Actor::system(), ['ujian_tulis_hasil_id' => $hasil->id, 'status' => 'batal']))->toThrow(ValidationException::class, 'izin, sakit');

    jalankan(CatatInsiden::class, Actor::fromUser($pengawas->user, Channel::Web), ['ujian_ruang_sesi_id' => $rs->id, 'jenis' => 'kesehatan', 'tingkat' => 'sedang', 'kronologi' => 'Peserta pusing di menit ke-30.']);

    masukSebagai(pengguna('admin_unit', [$s['j']['tmi']]));
    Livewire::test(HariHEvent::class, ['record' => $s['event']->id])->assertOk()
        ->assertSee('Ruang 1')->assertSee('Ustadz Pengawas')->assertSee('BA belum')->assertSee('Peserta pusing')->assertSee('Selesai');
});
