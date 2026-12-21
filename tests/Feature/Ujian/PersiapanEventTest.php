<?php

use App\Actions\Ujian\AturRuangEvent;
use App\Actions\Ujian\DaftarkanPesertaEvent;
use App\Actions\Ujian\SalinEvent;
use App\Actions\Ujian\SimpanAgenda;
use App\Actions\Ujian\SimpanEvent;
use App\Actions\Ujian\SimpanKepanitiaan;
use App\Agent\Actor;
use App\Enums\RumpunMapel;
use App\Enums\StatusEvent;
use App\Models\AuditLog;
use App\Models\Ruang;
use App\Models\UjianAgenda;
use App\Models\UjianEvent;
use App\Models\UjianKepanitiaan;
use App\Models\UjianTulisJadwal;
use App\Support\Ujian\KalenderIcs;
use Illuminate\Validation\ValidationException;

/* Tahap 12C-2 (2/11): salin event, timeline, panitia, dan kalender .ics. */

function eventTulisUji(array $j, array $ganti = []): UjianEvent
{
    $id = jalankan(SimpanEvent::class, Actor::system(), [
        'unit_id' => $j['tmi']->id, 'tahun_ajaran_id' => $j['biasa']->tahun_ajaran_id, 'semester' => 1, 'jenis_ujian' => 'PAS', 'nama' => 'PAS Ganjil',
        'moda_utama' => 'tulis', 'jalur' => 'pondok_tmi', 'tanggal_mulai' => '2026-12-14', 'tanggal_selesai' => '2026-12-19', 'kelas_ids' => [$j['biasa']->id], ...$ganti,
    ])->data['id'];

    return UjianEvent::query()->withoutGlobalScopes()->findOrFail($id);
}

it('menyalin persiapan event dengan tanggal bergeser tanpa peserta', function () {
    hariUji();
    $j = duaJalurUji();
    santriUji($j['tmi'], $j['biasa']);
    $event = eventTulisUji($j);
    $ustadz = ustadzUji();
    $ruang = Ruang::query()->create(['kode' => 'R1', 'nama' => 'Ruang 1']);
    jalankan(AturRuangEvent::class, Actor::system(), ['ujian_event_id' => $event->id, 'ruang' => [['ruang_id' => $ruang->id, 'baris' => 5, 'kolom' => 4]]]);
    jalankan(DaftarkanPesertaEvent::class, Actor::system(), ['ujian_event_id' => $event->id]);
    jalankan(SimpanAgenda::class, Actor::system(), ['ujian_event_id' => $event->id, 'agenda' => [['judul' => 'Kumpul naskah', 'mulai' => '2026-12-01', 'selesai' => '2026-12-05', 'progres' => 100]]]);
    jalankan(SimpanKepanitiaan::class, Actor::system(), ['ujian_event_id' => $event->id, 'panitia' => [['pegawai_id' => $ustadz->id, 'jabatan' => 'Ketua']]]);
    $mapel = mapelRumpun($j['tmi'], RumpunMapel::KepesantrenanTmi, 'FQH');
    UjianTulisJadwal::query()->create(['ujian_event_id' => $event->id, 'mapel_id' => $mapel->id, 'tingkat' => 4, 'tanggal' => '2026-12-15', 'sesi_ke' => 1,
        'mulai' => '2026-12-15 07:30', 'selesai' => '2026-12-15 09:00', 'dikunci' => true]);

    $hasil = jalankan(SalinEvent::class, Actor::system(), ['ujian_event_id' => $event->id, 'nama' => 'PAS Genap', 'tanggal_mulai' => '2027-06-07']);
    $baru = UjianEvent::query()->withoutGlobalScopes()->findOrFail($hasil->data['id']);

    expect($baru->status)->toBe(StatusEvent::Draft)
        ->and($baru->disalin_dari_id)->toBe($event->id)
        ->and($baru->tanggal_selesai->toDateString())->toBe('2027-06-12')
        ->and($baru->peserta()->count())->toBe(0)
        ->and($baru->kelas()->pluck('kelas.id')->all())->toBe([$j['biasa']->id])
        ->and($baru->ruang()->count())->toBe(1)
        ->and(UjianAgenda::query()->where('ujian_event_id', $baru->id)->sole()->only(['progres']))->toBe(['progres' => 0])
        ->and(UjianAgenda::query()->where('ujian_event_id', $baru->id)->sole()->mulai->toDateString())->toBe('2027-05-25')
        ->and(UjianKepanitiaan::query()->where('ujian_event_id', $baru->id)->count())->toBe(1)
        ->and(UjianTulisJadwal::query()->where('ujian_event_id', $baru->id)->sole()->mulai->format('Y-m-d H:i'))->toBe('2027-06-08 07:30')
        ->and(UjianTulisJadwal::query()->where('ujian_event_id', $baru->id)->sole()->dikunci)->toBeFalse()
        ->and(AuditLog::query()->where('action', 'ujian.salin_event')->exists())->toBeTrue();
});

it('menolak agenda terbalik dan panitia ganda pada jabatan yang sama', function () {
    $j = duaJalurUji();
    $event = eventTulisUji($j);
    $ustadz = ustadzUji();

    expect(fn () => jalankan(SimpanAgenda::class, Actor::system(), ['ujian_event_id' => $event->id, 'agenda' => [['judul' => 'X', 'mulai' => '2026-12-05', 'selesai' => '2026-12-01']]]))
        ->toThrow(ValidationException::class)
        ->and(fn () => jalankan(SimpanKepanitiaan::class, Actor::system(), ['ujian_event_id' => $event->id, 'panitia' => [
            ['pegawai_id' => $ustadz->id, 'jabatan' => 'Anggota'], ['pegawai_id' => $ustadz->id, 'jabatan' => 'anggota '],
        ]]))->toThrow(ValidationException::class);
});

it('membuat kalender ics yang sah tanpa data peserta', function () {
    $j = duaJalurUji();
    santriUji($j['tmi'], $j['biasa'], ['nama' => 'Ahmad Rahasia']);
    $event = eventTulisUji($j, ['nama' => 'PAS; Ganjil, 2026']);
    $mapel = mapelRumpun($j['tmi'], RumpunMapel::KepesantrenanTmi, 'FQH');
    UjianTulisJadwal::query()->create(['ujian_event_id' => $event->id, 'mapel_id' => $mapel->id, 'tingkat' => 4, 'tanggal' => '2026-12-15', 'sesi_ke' => 1,
        'mulai' => '2026-12-15 07:30', 'selesai' => '2026-12-15 09:00']);

    $ics = KalenderIcs::untuk($event);

    expect($ics)->toStartWith("BEGIN:VCALENDAR\r\n")->toEndWith("END:VCALENDAR\r\n")
        ->toContain('X-WR-CALNAME:PAS\\; Ganjil\\, 2026')
        ->toContain('DTSTART:20261215T003000Z')
        ->not->toContain('Ahmad Rahasia');

    foreach (explode("\r\n", $ics) as $baris) {
        expect(strlen($baris))->toBeLessThanOrEqual(75);
    }
});

it('mencatat unduhan kalender di audit dan menolak pengguna tanpa izin', function () {
    $j = duaJalurUji();
    $event = eventTulisUji($j);
    $totp = ['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'];

    $this->actingAs(pengguna('musyrif', [$j['tmi']], $totp))->get(route('filament.admin.ujian.ics', ['ujianEvent' => $event->id]))->assertForbidden();
    $this->actingAs(pengguna('wakil_kurikulum', [$j['tmi']], $totp))->get(route('filament.admin.ujian.ics', ['ujianEvent' => $event->id]))
        ->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8');
    expect(AuditLog::query()->where('action', 'ujian.catat_cetak_ujian')->exists())->toBeTrue();

    $this->actingAs(pengguna('bendahara', [$j['tmi']], $totp))->get(route('filament.admin.ujian.ics', ['ujianEvent' => $event->id]))->assertOk();
});
