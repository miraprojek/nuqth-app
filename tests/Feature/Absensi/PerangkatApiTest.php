<?php

use App\Actions\Absensi\AbsenWajahKiosk;
use App\Actions\Absensi\BuatPerangkat;
use App\Actions\Absensi\CatatAbsensiHarian;
use App\Actions\Absensi\CatatPersetujuanData;
use App\Actions\Absensi\DaftarkanKartuRfid;
use App\Actions\Absensi\PutarTokenPerangkat;
use App\Actions\Absensi\TempelKartu;
use App\Actions\Absensi\UbahStatusKartuRfid;
use App\Actions\Absensi\UbahStatusPerangkat;
use App\Actions\Akademik\BuatAgendaKalender;
use App\Agent\Actor;
use App\Http\Middleware\AutentikasiPerangkat;
use App\Models\AbsensiHarian;
use App\Models\AbsensiPegawai;
use App\Models\AuditLog;
use App\Models\KartuRfid;
use App\Models\KedatanganSantri;
use App\Models\Pegawai;
use App\Models\PerangkatAbsen;
use App\Models\Santri;
use App\Models\TempelRfid;
use App\Models\Unit;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Cookie;

beforeEach(fn () => hariUji());

function kartuUji(Santri|Pegawai $orang, string $uid): KartuRfid
{
    $id = jalankan(DaftarkanKartuRfid::class, Actor::system(), [
        'uid' => $uid, 'pemilik_type' => $orang instanceof Santri ? 'santri' : 'pegawai', 'pemilik_id' => $orang->id,
    ])->data['id'];

    return KartuRfid::query()->withoutGlobalScopes()->findOrFail($id);
}

/** @param array<string, mixed> $isi */
function tempel(string $token, array $isi): TestResponse
{
    return test()->withToken($token)->postJson('/api/perangkat/v1/tempel', $isi);
}

// ---------------------------------------------------------------- Autentikasi perangkat

it('menolak permintaan tanpa token, token salah, perangkat nonaktif, dan token lama setelah diganti', function () {
    ['perangkat' => $p, 'token' => $token] = perangkatUji();

    $this->postJson('/api/perangkat/v1/tempel', ['uid' => 'A1B2C3D4'])->assertUnauthorized()->assertJson(['status' => 'rejected']);
    tempel('nqp_salah', ['uid' => 'A1B2C3D4'])->assertUnauthorized();
    $this->withToken($token)->getJson('/api/perangkat/v1/ping')->assertOk()->assertJsonPath('data.mode', 'harian');

    $baru = (string) jalankan(PutarTokenPerangkat::class, Actor::system(), ['perangkat_id' => $p->id])->data['token'];
    tempel($token, ['uid' => 'A1B2C3D4'])->assertUnauthorized();
    tempel($baru, ['uid' => 'A1B2C3D4'])->assertOk();

    jalankan(UbahStatusPerangkat::class, Actor::system(), ['perangkat_id' => $p->id, 'aktif' => false]);
    tempel($baru, ['uid' => 'A1B2C3D4'])->assertUnauthorized();

    // hanya hash yang disimpan
    expect(PerangkatAbsen::query()->withoutGlobalScopes()->findOrFail($p->id)->token_hash)->toBe(PerangkatAbsen::hashToken($baru))
        ->and(json_encode(AuditLog::query()->get()->toArray()))->not->toContain($baru);
});

it('aksi perangkat hanya untuk aktor perangkat', function () {
    expect(fn () => jalankan(TempelKartu::class, admin(), ['uid' => 'A1B2C3D4']))->toThrow(AuthorizationException::class)
        ->and(fn () => jalankan(AbsenWajahKiosk::class, admin(), ['embedding' => vektorWajah(1)]))->toThrow(AuthorizationException::class);
});

// ---------------------------------------------------------------- RFID mode harian

it('tempel kartu santri mengisi Hadir metode rfid, tempel ganda diabaikan, dan tidak ada audit per tempel', function () {
    $k = kelasAbsen(2);
    ['token' => $token] = perangkatUji(unit: $k['unit']);
    kartuUji($k['santri'][0], '04:A1:B2:C3');
    $audit = AuditLog::query()->count();

    tempel($token, ['uid' => '04a1b2c3'])->assertOk()
        ->assertJsonPath('data.hasil', 'absen_harian')
        ->assertJsonPath('data.berhasil', true)
        ->assertJsonPath('data.nama', $k['santri'][0]->nama);

    hariUji('2026-12-14 08:00:30');
    tempel($token, ['uid' => '04A1B2C3'])->assertOk()->assertJsonPath('data.hasil', 'sudah_tercatat');

    $absen = AbsensiHarian::query()->withoutGlobalScopes()->where('santri_id', $k['santri'][0]->id)->sole();
    expect($absen->status->value)->toBe('hadir')
        ->and($absen->metode->value)->toBe('rfid')
        ->and(TempelRfid::query()->count())->toBe(2)
        ->and(AuditLog::query()->count())->toBe($audit);
});

it('tidak menimpa status yang sudah dicatat manual', function () {
    $k = kelasAbsen(1);
    ['token' => $token] = perangkatUji();
    kartuUji($k['santri'][0], 'B1B2B3B4');
    jalankan(CatatAbsensiHarian::class, Actor::system(), ['kelas_id' => $k['kelas']->id, 'tanggal' => '2026-12-14', 'entri' => entriAbsen($k['santri'], [$k['santri'][0]->id => 'sakit'])]);

    tempel($token, ['uid' => 'B1B2B3B4'])->assertOk()->assertJsonPath('data.hasil', 'sudah_tercatat');

    expect(AbsensiHarian::query()->withoutGlobalScopes()->where('santri_id', $k['santri'][0]->id)->sole()->status->value)->toBe('sakit');
});

it('menolak dan mencatat tempel di hari libur, kartu tak dikenal, kartu hilang, dan santri unit lain', function () {
    $k = kelasAbsen(2);
    ['token' => $token, 'perangkat' => $p] = perangkatUji(unit: $k['unit']);
    $hilang = kartuUji($k['santri'][1], 'C1C2C3C4');
    jalankan(UbahStatusKartuRfid::class, Actor::system(), ['rfid_card_id' => $hilang->id, 'status' => 'hilang']);
    kartuUji($k['santri'][0], 'D1D2D3D4');
    $lain = santriUji(unit('MA', 'ma'), kelasUji(Unit::query()->where('kode', 'MA')->sole()));
    kartuUji($lain, 'E1E2E3E4');

    tempel($token, ['uid' => 'FFFF0000'])->assertOk()->assertJsonPath('data.berhasil', false)->assertJsonPath('data.nama', null);
    tempel($token, ['uid' => 'C1C2C3C4'])->assertOk()->assertJsonPath('data.hasil', 'ditolak');
    tempel($token, ['uid' => 'E1E2E3E4'])->assertOk()->assertJsonPath('data.hasil', 'ditolak');
    tempel($token, ['uid' => 'zz'])->assertOk()->assertJsonPath('data.hasil', 'ditolak');
    tempel($token, ['uid' => 'D1D2D3D4', 'waktu' => '2026-12-12 08:00:00'])->assertOk()->assertJsonPath('data.hasil', 'ditolak');

    hariUji('2026-12-18 08:00:00'); // Jumat: bukan hari sekolah bawaan
    tempel($token, ['uid' => 'D1D2D3D4'])->assertOk()->assertJsonPath('data.hasil', 'ditolak');

    expect(TempelRfid::query()->where('perangkat_id', $p->id)->where('hasil', 'ditolak')->count())->toBe(6)
        ->and(AbsensiHarian::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('respons perangkat tidak memuat data sensitif', function () {
    $k = kelasAbsen(1);
    $santri = $k['santri'][0];
    $santri->forceFill(['nik' => '3502011234560001'])->save();
    ['token' => $token] = perangkatUji();
    kartuUji($santri, 'A9A9A9A9');

    $json = tempel($token, ['uid' => 'A9A9A9A9'])->assertOk()->json();

    expect(array_keys($json['data']))->toEqualCanonicalizing(['hasil', 'berhasil', 'pesan', 'nama', 'waktu'])
        ->and(json_encode($json))->not->toContain('3502011234560001')
        ->not->toContain($token)
        ->not->toContain('A9A9A9A9');
});

// ---------------------------------------------------------------- Mode pegawai

it('mode pegawai: tempel pertama masuk, setelah jeda pulang, kartu santri ditolak', function () {
    $unit = unit();
    $pegawai = ustadzUji($unit);
    ['token' => $token] = perangkatUji(mode: 'pegawai');
    kartuUji($pegawai, '11223344');
    $santri = santriUji($unit);
    kartuUji($santri, '55667788');

    tempel($token, ['uid' => '11223344'])->assertJsonPath('data.hasil', 'pegawai_masuk');
    hariUji('2026-12-14 08:00:20');
    tempel($token, ['uid' => '11223344'])->assertJsonPath('data.hasil', 'sudah_tercatat');
    hariUji('2026-12-14 14:10:00');
    tempel($token, ['uid' => '11223344'])->assertJsonPath('data.hasil', 'pegawai_pulang');
    tempel($token, ['uid' => '55667788'])->assertJsonPath('data.hasil', 'ditolak');

    $baris = AbsensiPegawai::query()->withoutGlobalScopes()->where('pegawai_id', $pegawai->id)->sole();
    expect(substr((string) $baris->jam_masuk, 0, 5))->toBe('08:00')
        ->and(substr((string) $baris->jam_pulang, 0, 5))->toBe('14:10')
        ->and($baris->metode->value)->toBe('rfid');
});

// ---------------------------------------------------------------- Kiosk wajah

it('kiosk wajah mengenali santri berpersetujuan dan berhenti mengenali setelah persetujuan dicabut', function () {
    $k = kelasAbsen(2);
    [$a, $b] = $k['santri'];
    izinkanData($a, 'wajah');
    izinkanData($b, 'wajah');
    $va = daftarkanWajahUji($a, 21);
    daftarkanWajahUji($b, 22);
    ['token' => $token] = perangkatUji('kiosk', 'harian', $k['unit']);

    $this->withToken($token)->postJson('/api/perangkat/v1/wajah', ['embedding' => geserVektor($va, 0.02, 5)])
        ->assertOk()->assertJsonPath('data.berhasil', true)->assertJsonPath('data.nama', $a->nama)
        ->assertJsonMissingPath('data.embedding');

    expect(AbsensiHarian::query()->withoutGlobalScopes()->where('santri_id', $a->id)->sole()->metode->value)->toBe('wajah');

    $this->withToken($token)->postJson('/api/perangkat/v1/wajah', ['embedding' => vektorWajah(500)])
        ->assertOk()->assertJsonPath('data.hasil', 'tidak_dikenali');
    $this->withToken($token)->postJson('/api/perangkat/v1/wajah', ['embedding' => [1, 2]])->assertStatus(422);

    jalankan(CatatPersetujuanData::class, Actor::system(), ['santri_id' => $a->id, 'jenis' => 'wajah', 'status' => 'dicabut', 'cara' => 'portal']);
    hariUji('2026-12-14 09:00:00');
    $this->withToken($token)->postJson('/api/perangkat/v1/wajah', ['embedding' => geserVektor($va, 0.02, 6)])
        ->assertOk()->assertJsonPath('data.hasil', 'tidak_dikenali');
});

it('kiosk mode kedatangan mencatat kedatangan dan keterlambatan setelah libur', function () {
    $unit = unit();
    $s1 = santriUji($unit);
    $s2 = santriUji($unit);
    izinkanData($s1, 'wajah');
    izinkanData($s2, 'wajah');
    $v1 = daftarkanWajahUji($s1, 31);
    $v2 = daftarkanWajahUji($s2, 32);
    jalankan(BuatAgendaKalender::class, Actor::system(), ['judul' => 'Libur semester', 'jenis' => 'libur', 'tanggal_mulai' => '2026-12-05', 'tanggal_selesai' => '2026-12-14']);
    ['token' => $token] = perangkatUji('kiosk', 'kedatangan', $unit);

    hariUji('2026-12-14 10:00:00');
    $this->withToken($token)->postJson('/api/perangkat/v1/wajah', ['embedding' => $v1])->assertJsonPath('data.hasil', 'kedatangan');
    hariUji('2026-12-14 19:00:00');
    $this->withToken($token)->postJson('/api/perangkat/v1/wajah', ['embedding' => $v2])->assertJsonPath('data.hasil', 'kedatangan');
    hariUji('2026-12-14 19:05:00');
    $this->withToken($token)->postJson('/api/perangkat/v1/wajah', ['embedding' => $v1])->assertJsonPath('data.hasil', 'sudah_tercatat');

    expect(KedatanganSantri::query()->withoutGlobalScopes()->where('santri_id', $s1->id)->sole()->terlambat)->toBeFalse()
        ->and(KedatanganSantri::query()->withoutGlobalScopes()->where('santri_id', $s2->id)->sole()->terlambat)->toBeTrue()
        ->and(KedatanganSantri::query()->withoutGlobalScopes()->where('santri_id', $s2->id)->sole()->metode->value)->toBe('wajah');
});

it('pembaca RFID tidak bisa dipakai sebagai kiosk wajah', function () {
    ['token' => $token] = perangkatUji();

    $this->withToken($token)->postJson('/api/perangkat/v1/wajah', ['embedding' => vektorWajah(1)])->assertStatus(422);
});

// ---------------------------------------------------------------- Aktivasi kiosk (browser tablet)

it('mengaktifkan tablet kiosk lewat tautan sekali pakai dan menyimpan token di cookie httpOnly', function () {
    $hasil = jalankan(BuatPerangkat::class, Actor::system(), ['nama' => 'Kiosk gerbang', 'jenis' => 'kiosk', 'mode' => 'harian']);
    $kode = (string) $hasil->data['kode_aktivasi'];

    expect($hasil->data)->not->toHaveKey('token')
        ->and($hasil->data['url_aktivasi'])->toContain($kode);

    $this->get('/kiosk')->assertOk()->assertSee('Tablet belum diaktifkan');

    $resp = $this->get("/kiosk/aktivasi/{$kode}")->assertOk()->assertSee('Kiosk aktif');
    $cookie = collect($resp->headers->getCookies())->first(fn (Cookie $c): bool => $c->getName() === AutentikasiPerangkat::COOKIE);
    expect($cookie)->not->toBeNull()
        ->and($cookie->isHttpOnly())->toBeTrue()
        ->and($cookie->getSameSite())->toBe('strict');

    $this->get("/kiosk/aktivasi/{$kode}")->assertOk()->assertSee('Tautan tidak berlaku');

    $token = (string) PerangkatAbsen::query()->withoutGlobalScopes()->findOrFail($hasil->data['id'])->token_hash;
    expect($token)->not->toBe('');
});

it('layar kiosk tampil dengan cookie perangkat dan endpoint kiosk menerima cookie tanpa token CSRF', function () {
    $k = kelasAbsen(1);
    ['token' => $token] = perangkatUji('kiosk', 'harian');
    kartuUji($k['santri'][0], 'ABCDEF01');

    $this->withCookie(AutentikasiPerangkat::COOKIE, $token)->get('/kiosk')->assertOk()->assertSee('Mulai kiosk')->assertSee('face-api', false);
    // postJson hanya mengirim cookie bila withCredentials (meniru fetch credentials: 'same-origin').
    $this->withCredentials()->withCookie(AutentikasiPerangkat::COOKIE, $token)->postJson('/kiosk/tempel', ['uid' => 'ABCDEF01'])
        ->assertOk()->assertJsonPath('data.hasil', 'absen_harian');
    $this->withCredentials()->withCookie(AutentikasiPerangkat::COOKIE, 'nqk_palsu')->postJson('/kiosk/tempel', ['uid' => 'ABCDEF01'])->assertUnauthorized();
});

it('tautan aktivasi kedaluwarsa setelah 24 jam', function () {
    $kode = (string) jalankan(BuatPerangkat::class, Actor::system(), ['nama' => 'Kiosk', 'jenis' => 'kiosk', 'mode' => 'harian'])->data['kode_aktivasi'];

    hariUji('2026-12-15 08:01:00');
    $this->get("/kiosk/aktivasi/{$kode}")->assertOk()->assertSee('Tautan tidak berlaku');
});

it('menolak kartu dengan UID sudah terdaftar dan mengganti kartu aktif lama', function () {
    $unit = unit();
    $s = santriUji($unit);
    kartuUji($s, 'AAAA1111');
    kartuUji($s, 'AAAA2222');

    expect(KartuRfid::query()->where('pemilik_id', $s->id)->where('status', 'aktif')->pluck('uid')->all())->toBe(['AAAA2222'])
        ->and(fn () => kartuUji(santriUji($unit), 'aaaa:1111'))->toThrow(ValidationException::class);
});
