<?php

use App\Actions\Absensi\CatatAbsensiHarian;
use App\Actions\Absensi\CatatAbsensiSesi;
use App\Actions\Absensi\KoreksiAbsensi;
use App\Actions\Absensi\ScanKartuSesi;
use App\Actions\Absensi\TugaskanPengganti;
use App\Agent\Channel;
use App\Agent\Risk;
use App\Enums\JenisPegawai;
use App\Enums\StatusKepegawaian;
use App\Models\AbsensiHarian;
use App\Models\AbsensiSesi;
use App\Models\AuditLog;
use App\Models\KalenderEvent;
use App\Models\Kelas;
use App\Models\Pegawai;
use App\Models\Santri;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

beforeEach(fn () => hariUji());

function waliKelasUji(Kelas $kelas): User
{
    $user = pengguna('wali_kelas', [$kelas->unit_id], ['name' => 'Wali Kelas Uji']);
    $pegawai = Pegawai::query()->create([
        'user_id' => $user->id, 'unit_id' => $kelas->unit_id, 'jenis' => JenisPegawai::Ustadz,
        'status_kepegawaian' => StatusKepegawaian::Tetap, 'is_aktif' => true,
    ]);
    $kelas->update(['wali_kelas_id' => $pegawai->id]);

    return $user;
}

it('wali kelas mengabsen harian seluruh kelas sekaligus dan tercatat satu entri audit', function () {
    $k = kelasAbsen(3);
    $wali = waliKelasUji($k['kelas']);
    [$a, $b, $c] = $k['santri'];

    $hasil = jalankan(CatatAbsensiHarian::class, $wali, [
        'kelas_id' => $k['kelas']->id,
        'entri' => entriAbsen($k['santri'], [$b->id => 'sakit', $c->id => 'alpa']),
    ]);

    expect($hasil->isOk())->toBeTrue()
        ->and($hasil->data['ringkasan'])->toBe(['hadir' => 1, 'sakit' => 1, 'alpa' => 1])
        ->and(AbsensiHarian::query()->count())->toBe(3)
        ->and(AbsensiHarian::query()->where('santri_id', $a->id)->value('dicatat_oleh'))->toBe($wali->id)
        ->and(AuditLog::query()->where('action', 'absensi.catat_absensi_harian')->count())->toBe(1);

    // Kirim ulang tanpa perubahan: tidak ada audit baru.
    $ulang = jalankan(CatatAbsensiHarian::class, $wali, ['kelas_id' => $k['kelas']->id, 'entri' => entriAbsen($k['santri'], [$b->id => 'sakit', $c->id => 'alpa'])]);
    expect($ulang->warnings)->toContain('Tidak ada perubahan.')
        ->and(AuditLog::query()->where('action', 'absensi.catat_absensi_harian')->count())->toBe(1);

    // Ubah satu status di hari yang sama: before/after hanya baris yang berubah.
    jalankan(CatatAbsensiHarian::class, $wali, ['kelas_id' => $k['kelas']->id, 'entri' => entriAbsen($k['santri'], [$b->id => 'sakit'])]);
    $audit = AuditLog::query()->where('action', 'absensi.catat_absensi_harian')->latest('id')->first();
    expect($audit->after['perubahan'])->toBe([$c->id => 'alpa → hadir'])
        ->and($audit->before['perubahan'])->toBe([$c->id => 'alpa']);
});

it('wali kelas tidak boleh mengabsen harian kelas lain dan ustadz biasa tidak punya izin harian', function () {
    $k = kelasAbsen(1);
    $lain = kelasUji($k['unit'], nama: '7B');
    $wali = waliKelasUji($lain);

    expect(fn () => jalankan(CatatAbsensiHarian::class, $wali, ['kelas_id' => $k['kelas']->id, 'entri' => entriAbsen($k['santri'])]))
        ->toThrow(AuthorizationException::class);

    expect(fn () => jalankan(CatatAbsensiHarian::class, $k['ustadz']->user, ['kelas_id' => $k['kelas']->id, 'entri' => entriAbsen($k['santri'])]))
        ->toThrow(AuthorizationException::class);
});

it('menolak santri yang bukan anggota kelas', function () {
    $k = kelasAbsen(1);
    $asing = santriUji($k['unit'], kelasUji($k['unit'], nama: '7C'));

    expect(fn () => jalankan(CatatAbsensiHarian::class, admin(), ['kelas_id' => $k['kelas']->id, 'entri' => entriAbsen([$k['santri'][0], $asing])]))
        ->toThrow(ValidationException::class, 'bukan anggota aktif kelas 7A');
});

it('menolak absen di hari libur kalender dan di hari yang bukan hari sekolah', function () {
    $k = kelasAbsen(1);
    KalenderEvent::query()->create(['judul' => 'Libur Maulid', 'jenis' => 'libur', 'tanggal_mulai' => '2026-12-14', 'tanggal_selesai' => '2026-12-14']);

    expect(fn () => jalankan(CatatAbsensiHarian::class, admin(), ['kelas_id' => $k['kelas']->id, 'entri' => entriAbsen($k['santri'])]))
        ->toThrow(ValidationException::class, 'libur: Libur Maulid');

    hariUji('2026-12-18 08:00:00'); // Jumat

    expect(fn () => jalankan(CatatAbsensiHarian::class, admin(), ['kelas_id' => $k['kelas']->id, 'entri' => entriAbsen($k['santri'])]))
        ->toThrow(ValidationException::class, 'Jumat bukan hari sekolah');
});

it('agenda efektif khusus menjadikan Jumat hari efektif', function () {
    $k = kelasAbsen(1);
    hariUji('2026-12-18 08:00:00');
    KalenderEvent::query()->create(['judul' => 'Masuk remedial', 'jenis' => 'efektif_khusus', 'tanggal_mulai' => '2026-12-18', 'tanggal_selesai' => '2026-12-18']);

    expect(jalankan(CatatAbsensiHarian::class, admin(), ['kelas_id' => $k['kelas']->id, 'entri' => entriAbsen($k['santri'])])->isOk())->toBeTrue();
});

it('hari yang sudah lewat hanya lewat Koreksi Absensi dengan alasan', function () {
    $k = kelasAbsen(2);
    $kemarin = '2026-12-13'; // Ahad = hari sekolah

    expect(fn () => jalankan(CatatAbsensiHarian::class, admin(), ['kelas_id' => $k['kelas']->id, 'tanggal' => $kemarin, 'entri' => entriAbsen($k['santri'])]))
        ->toThrow(ValidationException::class, 'Koreksi Absensi');

    $wakil = pengguna('wakil_kesiswaan', [$k['unit']]);

    expect(fn () => jalankan(KoreksiAbsensi::class, $wakil, ['jenis' => 'harian', 'kelas_id' => $k['kelas']->id, 'tanggal' => $kemarin, 'entri' => entriAbsen($k['santri'])]))
        ->toThrow(ValidationException::class);

    $hasil = jalankan(KoreksiAbsensi::class, $wakil, [
        'jenis' => 'harian', 'kelas_id' => $k['kelas']->id, 'tanggal' => $kemarin,
        'alasan' => 'Lupa diabsen, susulan dari buku kelas', 'entri' => entriAbsen($k['santri'], [$k['santri'][1]->id => 'izin']),
    ]);

    expect($hasil->isOk())->toBeTrue()
        ->and(AbsensiHarian::query()->whereDate('tanggal', $kemarin)->count())->toBe(2)
        ->and(AuditLog::query()->where('action', 'absensi.koreksi_absensi')->sole()->after['alasan'])->toBe('Lupa diabsen, susulan dari buku kelas');

    // Wali kelas tidak memegang izin koreksi.
    expect(fn () => jalankan(KoreksiAbsensi::class, waliKelasUji($k['kelas']), ['jenis' => 'harian', 'kelas_id' => $k['kelas']->id, 'tanggal' => $kemarin, 'alasan' => 'coba koreksi', 'entri' => entriAbsen($k['santri'])]))
        ->toThrow(AuthorizationException::class);
});

it('ustadz mengabsen sesi miliknya, tidak boleh sesi ustadz lain atau di hari selain hari jadwal', function () {
    $k = kelasAbsen(3);
    $lain = kelasAbsen(1, $k['unit'], '7B');

    $hasil = jalankan(CatatAbsensiSesi::class, $k['ustadz']->user, ['jadwal_id' => $k['jadwal']->id, 'entri' => entriAbsen($k['santri'], [$k['santri'][2]->id => 'alpa'])]);
    expect($hasil->isOk())->toBeTrue()
        ->and(AbsensiSesi::query()->withoutGlobalScopes()->count())->toBe(3);

    expect(fn () => jalankan(CatatAbsensiSesi::class, $k['ustadz']->user, ['jadwal_id' => $lain['jadwal']->id, 'entri' => entriAbsen($lain['santri'])]))
        ->toThrow(AuthorizationException::class);

    hariUji('2026-12-15 08:00:00'); // Selasa, jadwal Senin

    expect(fn () => jalankan(CatatAbsensiSesi::class, $k['ustadz']->user, ['jadwal_id' => $k['jadwal']->id, 'entri' => entriAbsen($k['santri'])]))
        ->toThrow(ValidationException::class, 'terjadwal hari Senin');
});

it('ustadz pengganti boleh mengabsen sesi yang ia gantikan hanya pada tanggal itu dan melihat santrinya', function () {
    $k = kelasAbsen(2);
    $pengganti = ustadzUji($k['unit'], 'Ust. Pengganti');

    expect(fn () => jalankan(CatatAbsensiSesi::class, $pengganti->user, ['jadwal_id' => $k['jadwal']->id, 'entri' => entriAbsen($k['santri'])]))
        ->toThrow(AuthorizationException::class);

    jalankan(TugaskanPengganti::class, pengguna('wakil_kurikulum', [$k['unit']]), [
        'jadwal_id' => $k['jadwal']->id, 'pegawai_pengganti_id' => $pengganti->id, 'alasan' => 'Pengampu sakit',
    ]);

    $this->actingAs($pengganti->user);
    expect(Santri::query()->whereKey($k['santri'][0]->id)->exists())->toBeTrue();

    expect(jalankan(CatatAbsensiSesi::class, $pengganti->user, ['jadwal_id' => $k['jadwal']->id, 'entri' => entriAbsen($k['santri'])])->isOk())->toBeTrue();

    hariUji('2026-12-21 08:00:00'); // Senin berikutnya: penugasan sudah tidak berlaku

    expect(fn () => jalankan(CatatAbsensiSesi::class, $pengganti->user, ['jadwal_id' => $k['jadwal']->id, 'entri' => entriAbsen($k['santri'])]))
        ->toThrow(AuthorizationException::class);
});

it('pindai QR kartu mencatat hadir, mengabaikan pindai ganda, dan menolak kartu kelas lain atau palsu', function () {
    $k = kelasAbsen(2);
    $asing = santriUji($k['unit'], kelasUji($k['unit'], nama: '7D'));
    $user = $k['ustadz']->user;
    $input = ['jadwal_id' => $k['jadwal']->id];

    $hasil = jalankan(ScanKartuSesi::class, $user, [...$input, 'kode' => $k['santri'][0]->isiQr()]);
    expect($hasil->data['sudah_tercatat'])->toBeFalse()
        ->and(AbsensiSesi::query()->withoutGlobalScopes()->sole()->metode->value)->toBe('qr')
        ->and(AbsensiSesi::query()->withoutGlobalScopes()->sole()->waktu_scan)->not->toBeNull();

    $ganda = jalankan(ScanKartuSesi::class, $user, [...$input, 'kode' => strtolower($k['santri'][0]->isiQr())]);
    expect($ganda->data['sudah_tercatat'])->toBeTrue()
        ->and(AbsensiSesi::query()->withoutGlobalScopes()->count())->toBe(1);

    expect(fn () => jalankan(ScanKartuSesi::class, $user, [...$input, 'kode' => $asing->isiQr()]))
        ->toThrow(ValidationException::class, 'bukan anggota kelas 7A');
    expect(fn () => jalankan(ScanKartuSesi::class, $user, [...$input, 'kode' => 'NUQTH:S:bukan-uuid']))
        ->toThrow(ValidationException::class, 'bukan kartu');
});

it('menyimpan absen sesi 32 santri dalam jumlah query yang terbatas', function () {
    $k = kelasAbsen(32);
    $user = $k['ustadz']->user;

    DB::enableQueryLog();
    jalankan(CatatAbsensiSesi::class, $user, ['jadwal_id' => $k['jadwal']->id, 'entri' => entriAbsen($k['santri'], [$k['santri'][5]->id => 'sakit'])]);
    $jumlah = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect(AbsensiSesi::query()->withoutGlobalScopes()->count())->toBe(32)
        ->and($jumlah)->toBeLessThan(45);
});

it('absen sesi R1 langsung jalan untuk agent R1, koreksi R2 masuk antrean, dry run tidak menyimpan', function () {
    $k = kelasAbsen(2);
    $agen = agentActor(Risk::R1);

    $dry = jalankan(CatatAbsensiSesi::class, $agen, ['jadwal_id' => $k['jadwal']->id, 'entri' => entriAbsen($k['santri'])], dryRun: true);
    expect($dry->dryRun)->toBeTrue()
        ->and(AbsensiSesi::query()->withoutGlobalScopes()->count())->toBe(0);

    expect(jalankan(CatatAbsensiSesi::class, $agen, ['jadwal_id' => $k['jadwal']->id, 'entri' => entriAbsen($k['santri'])])->isOk())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'absensi.catat_absensi_sesi')->value('channel'))->toBe(Channel::Mcp);

    $koreksi = jalankan(KoreksiAbsensi::class, $agen, ['jenis' => 'sesi', 'jadwal_id' => $k['jadwal']->id, 'tanggal' => '2026-12-14', 'alasan' => 'koreksi agent', 'entri' => entriAbsen($k['santri'], bawaan: 'alpa')]);
    expect($koreksi->isOk())->toBeFalse()
        ->and(AbsensiSesi::query()->withoutGlobalScopes()->where('status', 'alpa')->count())->toBe(0);
});
