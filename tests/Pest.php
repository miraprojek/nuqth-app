<?php

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\BahasaPengantar;
use App\Enums\JenisKelamin;
use App\Enums\JenisPegawai;
use App\Enums\KelompokMapel;
use App\Enums\ProfilJam;
use App\Enums\Semester;
use App\Enums\StatusKelasSantri;
use App\Enums\StatusKepegawaian;
use App\Enums\StatusSantri;
use App\Models\Jadwal;
use App\Models\JamPelajaran;
use App\Models\Kelas;
use App\Models\KelasSantri;
use App\Models\Mapel;
use App\Models\MapelKelas;
use App\Models\Pegawai;
use App\Models\Santri;
use App\Models\TahunAjaran;
use App\Models\Unit;
use App\Models\User;
use App\Support\Peran;
use Carbon\CarbonImmutable;
use Database\Seeders\PeranSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
*/

pest()->extend(TestCase::class)->in('Unit');

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature', 'Mcp');

/*
|--------------------------------------------------------------------------
| Helper
|--------------------------------------------------------------------------
*/

/** Buat peran & izin bawaan (config/nuqth_izin.php) bila belum ada. */
function seedPeran(): void
{
    if (! Role::query()->where('name', Peran::SUPER_ADMIN)->exists()) {
        app(PeranSeeder::class)->run(app(PermissionRegistrar::class));
    }
}

/**
 * User aktif berperan tertentu, opsional ditugaskan ke unit.
 *
 * @param  list<Unit|int>  $units
 * @param  array<string, mixed>  $attributes
 */
function pengguna(string $peran, array $units = [], array $attributes = []): User
{
    seedPeran();

    $user = User::factory()->create($attributes);
    $user->assignRole($peran);
    $user->units()->sync(array_map(fn (Unit|int $u): int => $u instanceof Unit ? $u->id : $u, $units));

    return $user->fresh() ?? $user;
}

/** Super Admin aktif dengan verifikasi dua langkah terpasang (agar tidak dialihkan ke setup 2FA). */
function admin(): User
{
    return pengguna(Peran::SUPER_ADMIN, attributes: [
        'name' => 'Admin Uji',
        'app_authentication_secret' => 'JBSWY3DPEHPK3PXP',
    ]);
}

function unit(string $kode = 'TMI', string $jenjang = 'tmi'): Unit
{
    return Unit::query()->create(['kode' => $kode, 'nama' => "Unit {$kode}", 'jenjang' => $jenjang]);
}

/**
 * Actor agent dengan izin penuh pada skop uji.
 *
 * @param  list<string>  $permissions
 */
function agentActor(Risk $maxDirectRisk = Risk::R0, array $permissions = [Actor::ALL_PERMISSIONS]): Actor
{
    $owner = User::factory()->create(['name' => 'Penanggung Jawab Agent']);

    return Actor::agent(
        agentTokenId: 99,
        responsibleUserId: $owner->id,
        permissions: $permissions,
        maxDirectRisk: $maxDirectRisk,
    );
}

/**
 * Jalankan Action lewat ActionRunner.
 *
 * @param  class-string<Action>  $action
 * @param  array<string, mixed>  $input
 */
function jalankan(string $action, Actor|User $actor, array $input = [], bool $dryRun = false): ActionResult
{
    $actor = $actor instanceof User ? Actor::fromUser($actor) : $actor;

    return app(ActionRunner::class)->run(app($action), $actor, $input, $dryRun);
}

/*
|--------------------------------------------------------------------------
| Helper Fase 2 (master data). Data awal dibuat langsung lewat model agar cepat;
| perilaku yang diuji selalu dijalankan lewat Action.
|--------------------------------------------------------------------------
*/

function taAktif(Unit $unit, string $nama = '2026/2027', bool $aktif = true): TahunAjaran
{
    $tahun = (int) substr($nama, 0, 4);

    return TahunAjaran::query()->create([
        'unit_id' => $unit->id,
        'nama' => $nama,
        'mulai' => "{$tahun}-07-13",
        'selesai' => ($tahun + 1).'-06-20',
        'semester_aktif' => Semester::Ganjil,
        'is_aktif' => $aktif,
    ]);
}

/** @param array<string, mixed> $attrs */
function kelasUji(Unit $unit, ?TahunAjaran $ta = null, string $nama = '7A', int $tingkat = 7, array $attrs = []): Kelas
{
    $ta ??= TahunAjaran::query()->where('unit_id', $unit->id)->where('is_aktif', true)->first() ?? taAktif($unit);

    return Kelas::query()->create([
        'unit_id' => $unit->id,
        'tahun_ajaran_id' => $ta->id,
        'tingkat' => $tingkat,
        'nama' => $nama,
        'profil_jam' => ProfilJam::Pagi,
        'kapasitas' => 32,
        ...$attrs,
    ]);
}

/** @param array<string, mixed> $attrs */
function santriUji(Unit $unit, ?Kelas $kelas = null, array $attrs = []): Santri
{
    static $urut = 0;
    $urut++;

    $santri = Santri::query()->create([
        'unit_id' => $unit->id,
        'nis' => $attrs['nis'] ?? sprintf('S%05d', $urut),
        'nama' => $attrs['nama'] ?? "Santri Uji {$urut}",
        'jk' => JenisKelamin::L,
        'status' => StatusSantri::Aktif,
        'tanggal_masuk' => '2026-07-13',
        'kelas_id' => $kelas?->id,
        ...$attrs,
    ]);

    if ($kelas !== null) {
        KelasSantri::query()->create([
            'kelas_id' => $kelas->id,
            'santri_id' => $santri->id,
            'tahun_ajaran_id' => $kelas->tahun_ajaran_id,
            'status' => StatusKelasSantri::Aktif,
            'mulai' => '2026-07-13',
        ]);
    }

    return $santri;
}

/** Pegawai ustadz + akunnya. */
function ustadzUji(?Unit $unit = null, string $nama = 'Ustadz Uji'): Pegawai
{
    $user = pengguna('ustadz', $unit ? [$unit] : [], ['name' => $nama]);

    return Pegawai::query()->create([
        'user_id' => $user->id,
        'unit_id' => $unit?->id,
        'jenis' => JenisPegawai::Ustadz,
        'status_kepegawaian' => StatusKepegawaian::Tetap,
        'is_aktif' => true,
    ]);
}

function jamUji(Unit $unit, int $urutan, string $mulai, string $selesai, ProfilJam $profil = ProfilJam::Pagi): JamPelajaran
{
    return JamPelajaran::query()->create([
        'unit_id' => $unit->id,
        'profil' => $profil,
        'urutan' => $urutan,
        'mulai' => $mulai,
        'selesai' => $selesai,
        'is_istirahat' => false,
    ]);
}

function mapelKelasUji(Kelas $kelas, ?Pegawai $pengampu = null, string $kode = 'FIQ'): MapelKelas
{
    $mapel = Mapel::query()->firstOrCreate(
        ['unit_id' => $kelas->unit_id, 'kode' => $kode],
        ['nama' => "Mapel {$kode}", 'kelompok' => KelompokMapel::Diniyah, 'kkm' => 70, 'bahasa_pengantar' => BahasaPengantar::Indonesia, 'urutan' => 1],
    );

    return MapelKelas::query()->create([
        'kelas_id' => $kelas->id,
        'mapel_id' => $mapel->id,
        'pegawai_id' => $pengampu?->id,
        'jam_per_minggu' => 2,
    ]);
}

/*
|--------------------------------------------------------------------------
| Helper Fase 3A (kehadiran)
|--------------------------------------------------------------------------
*/

/** Senin, 14 Desember 2026 pukul 08.00 — hari sekolah bawaan (Sabtu–Kamis). */
function hariUji(string $waktu = '2026-12-14 08:00:00'): void
{
    Illuminate\Support\Carbon::setTestNow($waktu);
    CarbonImmutable::setTestNow($waktu);
}

/**
 * Kelas lengkap untuk uji kehadiran: santri, ustadz pengampu (akun), jam & jadwal Senin.
 *
 * @return array{unit: Unit, kelas: Kelas, santri: list<Santri>, ustadz: Pegawai, jadwal: Jadwal, jam: JamPelajaran}
 */
function kelasAbsen(int $jumlahSantri = 3, ?Unit $unit = null, string $nama = '7A', string $mulai = '07:00', string $selesai = '07:40'): array
{
    $unit ??= unit('SMP', 'smp');
    $kelas = kelasUji($unit, nama: $nama);
    $santri = [];

    for ($i = 0; $i < $jumlahSantri; $i++) {
        $santri[] = santriUji($unit, $kelas);
    }

    $ustadz = ustadzUji($unit, "Ust. {$nama}");
    static $urut = 0;
    $jam = JamPelajaran::query()->where('unit_id', $unit->id)->where('mulai', $mulai.':00')->first() ?? jamUji($unit, ++$urut, $mulai, $selesai);
    $jadwal = Jadwal::query()->create([
        'kelas_id' => $kelas->id,
        'mapel_kelas_id' => mapelKelasUji($kelas, $ustadz, 'M'.$kelas->id)->id,
        'hari' => 1,
        'jam_pelajaran_id' => $jam->id,
    ]);

    return ['unit' => $unit, 'kelas' => $kelas, 'santri' => $santri, 'ustadz' => $ustadz, 'jadwal' => $jadwal, 'jam' => $jam];
}

/**
 * @param  list<Santri>  $santri
 * @param  array<int, string>  $kecuali  santri_id => status
 * @return list<array{santri_id: int, status: string}>
 */
function entriAbsen(array $santri, array $kecuali = [], string $bawaan = 'hadir'): array
{
    return array_map(fn (Santri $s): array => ['santri_id' => $s->id, 'status' => $kecuali[$s->id] ?? $bawaan], $santri);
}
