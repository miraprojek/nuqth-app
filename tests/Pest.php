<?php

use App\Accounting\PetaAkun;
use App\Actions\Absensi\AktifkanKiosk;
use App\Actions\Absensi\BuatPerangkat;
use App\Actions\Absensi\CatatPersetujuanData;
use App\Actions\Absensi\DaftarkanWajah;
use App\Actions\Action;
use App\Actions\Akademik\Nilai\SimpanNilai;
use App\Actions\Cbt\MulaiUjian;
use App\Actions\Cbt\SimpanJadwal;
use App\Actions\Cbt\SimpanSoalBank;
use App\Actions\Cbt\UbahStatusJadwal;
use App\Actions\Ijazah\SimpanKomponenUjianPraktik;
use App\Actions\Keuangan\AjukanPembatalan;
use App\Actions\Keuangan\PutuskanPersetujuan;
use App\Actions\Koperasi\AjukanTopup;
use App\Actions\Koperasi\BeliStok;
use App\Actions\Koperasi\SimpanOutlet;
use App\Actions\Koperasi\SimpanProduk;
use App\Actions\Koperasi\VerifikasiTopup;
use App\Actions\Lisan\AturUjianLisan;
use App\Actions\Lisan\SimpanPenguji;
use App\Actions\Lisan\SimpanPosLisan;
use App\Actions\Lisan\SimpanTemplateLisan;
use App\Actions\Lisan\SusunKelompok;
use App\Actions\Lisan\SusunPengujiOtomatis;
use App\Actions\Lisan\SusunRotasi;
use App\Actions\Mutu\SimpanStrukturOrganisasi;
use App\Actions\Organisasi\AktifkanMasaKhidmat;
use App\Actions\Organisasi\SimpanDivisi;
use App\Actions\Organisasi\SimpanMasaKhidmat;
use App\Actions\Organisasi\TugaskanPengurus;
use App\Actions\Potensi\Iq\InputIqEksternal;
use App\Actions\Potensi\Iq\VerifikasiIqEksternal;
use App\Actions\Potensi\Persetujuan\SimpanPersetujuanPotensi;
use App\Actions\Potensi\Portal\MulaiLembarPotensi;
use App\Actions\Potensi\Portal\SelesaikanLembarPotensi;
use App\Actions\Sistem\UbahPengaturan;
use App\Actions\Surat\AjukanSurat;
use App\Actions\Surat\SahkanSurat;
use App\Actions\Surat\SimpanProfilSurat;
use App\Actions\Surat\SimpanSuratResmi;
use App\Actions\Ujian\AturRuangEvent;
use App\Actions\Ujian\DaftarkanPesertaEvent;
use App\Actions\Ujian\ImporNilaiTulis;
use App\Actions\Ujian\SimpanEvent;
use App\Actions\Ujian\SimpanJadwalTulis;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Api\Skop;
use App\Enums\BahasaPengantar;
use App\Enums\Dana;
use App\Enums\JenisKelamin;
use App\Enums\JenisPegawai;
use App\Enums\KategoriTagihan;
use App\Enums\KelompokMapel;
use App\Enums\ProfilJam;
use App\Enums\ProgramTmi;
use App\Enums\RumpunMapel;
use App\Enums\Semester;
use App\Enums\StatusKelasSantri;
use App\Enums\StatusKepegawaian;
use App\Enums\StatusSantri;
use App\Enums\StatusSesiPotensi;
use App\Integrations\Ai\PenyediaPalsu;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\Servers\PondokServer;
use App\Models\AgentToken;
use App\Models\Akun;
use App\Models\BankSoal;
use App\Models\Jadwal;
use App\Models\JamPelajaran;
use App\Models\Kelas;
use App\Models\KelasSantri;
use App\Models\KomponenNilai;
use App\Models\KomponenUjianPraktik;
use App\Models\Mapel;
use App\Models\MapelKelas;
use App\Models\Pegawai;
use App\Models\PerangkatAbsen;
use App\Models\PotensiButir;
use App\Models\PotensiHasil;
use App\Models\PotensiInstrumen;
use App\Models\PotensiSesi;
use App\Models\Rapor;
use App\Models\Ruang;
use App\Models\Santri;
use App\Models\SuratKeluar;
use App\Models\TagihanJenis;
use App\Models\TahunAjaran;
use App\Models\Ujian;
use App\Models\UjianEvent;
use App\Models\UjianLisanGiliran;
use App\Models\UjianLisanMajelis;
use App\Models\UjianLisanPos;
use App\Models\UjianPeserta;
use App\Models\UjianTulisJadwal;
use App\Models\Unit;
use App\Models\User;
use App\Models\Wali;
use App\Support\Cbt\TokenCbt;
use App\Support\Cbt\UrutanBeku;
use App\Support\Dokumen\MonogramPdf;
use App\Support\Peran;
use Carbon\CarbonImmutable;
use Database\Seeders\KeuanganBawaanSeeder;
use Database\Seeders\PeranSeeder;
use Database\Seeders\PotensiMasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Mcp\Server\Testing\TestResponse as McpTestResponse;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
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
    ->in('Feature', 'Mcp', 'AgentEvals');

/* Fase 12: suite AI & MCP 100% luring — setiap HTTP keluar yang tidak dipalsukan langsung gagal. */
pest()->beforeEach(function () {
    Http::preventStrayRequests();
    PenyediaPalsu::reset();
    AgentKonteks::lupakan();
})->in('Mcp', 'Feature/Ai', 'AgentEvals');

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
    Carbon::setTestNow($waktu);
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

/*
|--------------------------------------------------------------------------
| Helper Fase 3B (wajah, lokasi, perangkat).
|--------------------------------------------------------------------------
*/

const LAT_PONDOK = -7.8687;
const LNG_PONDOK = 111.4621;

/**
 * Vektor wajah SINTETIS 128 angka (ternormalisasi), deterministik per benih.
 *
 * @return list<float>
 */
function vektorWajah(int $benih): array
{
    mt_srand($benih);
    $v = [];
    for ($i = 0; $i < 128; $i++) {
        $v[] = (mt_rand() / mt_getrandmax()) * 2 - 1;
    }
    $norma = sqrt(array_sum(array_map(fn (float $x): float => $x * $x, $v)));

    return array_map(fn (float $x): float => round($x / $norma, 6), $v);
}

/**
 * Geser vektor sedikit (derau seragam ±besar/2), meniru jepretan lain dari wajah yang sama.
 *
 * @param  list<float>  $v
 * @return list<float>
 */
function geserVektor(array $v, float $besar = 0.02, int $benih = 7): array
{
    mt_srand($benih);

    return array_map(fn (float $x): float => round($x + ((mt_rand() / mt_getrandmax()) - 0.5) * $besar, 6), $v);
}

/** Catat persetujuan wali (gps/wajah) untuk santri. */
function izinkanData(Santri $santri, string ...$jenis): void
{
    foreach ($jenis ?: ['gps', 'wajah'] as $j) {
        jalankan(CatatPersetujuanData::class, Actor::system(), [
            'santri_id' => $santri->id, 'jenis' => $j, 'status' => 'diberikan', 'cara' => 'formulir_kertas',
        ]);
    }
}

function aturGeofence(int $radius = 300): void
{
    jalankan(UbahPengaturan::class, Actor::system(), ['values' => ['absensi' => [
        'geofence' => [['nama' => 'Kompleks pondok', 'lat' => LAT_PONDOK, 'lng' => LNG_PONDOK, 'radius_m' => $radius]],
    ]]]);
}

/**
 * Daftarkan wajah sintetis untuk santri/pegawai.
 *
 * @return list<float> vektor dasar
 */
function daftarkanWajahUji(Santri|Pegawai $orang, int $benih): array
{
    $v = vektorWajah($benih);
    $santri = $orang instanceof Santri;

    jalankan(DaftarkanWajah::class, Actor::system(), [
        'person_type' => $santri ? 'santri' : 'pegawai',
        'person_id' => $orang->id,
        'sampel' => [geserVektor($v, 0.02, 1), geserVektor($v, 0.02, 2), geserVektor($v, 0.02, 3)],
        'persetujuan_diri' => ! $santri,
    ]);

    return $v;
}

/**
 * Perangkat + token Bearer siap pakai (kiosk sudah diaktifkan).
 *
 * @return array{perangkat: PerangkatAbsen, token: string}
 */
function perangkatUji(string $jenis = 'pembaca_rfid', string $mode = 'harian', ?Unit $unit = null): array
{
    $hasil = jalankan(BuatPerangkat::class, Actor::system(), array_filter([
        'nama' => "Perangkat {$jenis} {$mode}", 'jenis' => $jenis, 'mode' => $mode, 'unit_id' => $unit?->id,
    ]));
    $id = (int) $hasil->data['id'];
    $token = $hasil->data['token'] ?? (string) jalankan(AktifkanKiosk::class, Actor::perangkat($id), ['kode' => $hasil->data['kode_aktivasi']])->data['token'];

    return ['perangkat' => PerangkatAbsen::query()->withoutGlobalScopes()->findOrFail($id), 'token' => $token];
}

/** Masuk sebagai user (2FA dianggap terpasang). */
function masukSebagai(User $user): User
{
    $user->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
    test()->actingAs($user);

    return $user;
}

/*
|--------------------------------------------------------------------------
| Helper Fase 4 (akademik & rapor)
|--------------------------------------------------------------------------
*/

/**
 * Kelas siap dinilai: santri, ustadz pengampu (akun), mapel diniyah (KKM 70) dan komponen bawaan unit.
 *
 * @return array{unit: Unit, kelas: Kelas, santri: list<Santri>, ustadz: Pegawai, mk: MapelKelas, komponen: array<string, int>}
 */
function kelasNilai(int $jumlahSantri = 3, ?Unit $unit = null, string $nama = '7A'): array
{
    $unit ??= unit('SMP', 'smp');
    $kelas = kelasUji($unit, nama: $nama);
    $santri = [];

    for ($i = 1; $i <= $jumlahSantri; $i++) {
        $santri[] = santriUji($unit, $kelas, ['nama' => sprintf('Santri %s %02d', $nama, $i)]);
    }

    $ustadz = ustadzUji($unit);
    $mk = mapelKelasUji($kelas, $ustadz);

    foreach (KomponenNilai::BAWAAN as $i => $k) {
        KomponenNilai::query()->firstOrCreate(['unit_id' => $unit->id, 'kode' => $k['kode']], [...$k, 'urutan' => $i + 1, 'is_aktif' => true]);
    }

    return [
        'unit' => $unit,
        'kelas' => $kelas,
        'santri' => $santri,
        'ustadz' => $ustadz,
        'mk' => $mk,
        'komponen' => KomponenNilai::query()->where('unit_id', $unit->id)->pluck('id', 'kode')->map(fn ($id): int => (int) $id)->all(),
    ];
}

/**
 * Entri SimpanNilai: angka sama untuk semua komponen berlaku (diniyah: tanpa praktik).
 *
 * @param  list<Santri>  $santri
 * @param  array<string, int>  $komponen
 * @param  array<int, float|int|null>  $angkaPerSantri  indeks santri => angka
 * @return list<array{santri_id: int, komponen_nilai_id: int, angka: float|int|null}>
 */
function entriNilai(array $santri, array $komponen, array $angkaPerSantri, array $kecualiKomponen = ['praktik']): array
{
    $entri = [];

    foreach ($santri as $i => $s) {
        foreach ($komponen as $kode => $id) {
            if (in_array($kode, $kecualiKomponen, true)) {
                continue;
            }

            $entri[] = ['santri_id' => $s->id, 'komponen_nilai_id' => $id, 'angka' => $angkaPerSantri[$i] ?? null];
        }
    }

    return $entri;
}

/*
|--------------------------------------------------------------------------
| Helper Fase 6 (keuangan inti)
|--------------------------------------------------------------------------
*/

/** Bagan akun bawaan ISAK 35 + peta akun sistem. */
function coaUji(): PetaAkun
{
    app(KeuanganBawaanSeeder::class)->run();

    return PetaAkun::muat();
}

function akunUji(string $kode): Akun
{
    return Akun::query()->where('kode', $kode)->firstOrFail();
}

/** Jenis tagihan bulanan (bawaan: SPP Rp500.000 → akun 4101, dana tanpa pembatasan). */
function jenisTagihanUji(?Unit $unit = null, string $kode = 'SPP', int $nominal = 500000, string $akun = '4101', Dana $dana = Dana::TanpaPembatasan, KategoriTagihan $kategori = KategoriTagihan::Spp, string $periodik = 'bulanan'): TagihanJenis
{
    return TagihanJenis::query()->create([
        'unit_id' => $unit?->id, 'kode' => $kode, 'nama' => $kode === 'SPP' ? 'SPP/Syahriah' : $kode, 'kategori' => $kategori,
        'akun_pendapatan_id' => akunUji($akun)->id, 'dana' => $dana, 'nominal_bawaan' => $nominal,
        'periodik' => $periodik, 'jatuh_tempo_hari' => 10, 'is_aktif' => true,
    ]);
}

/** Pemeriksaan keseimbangan seluruh jurnal: Σ debit = Σ kredit untuk tiap jurnal & tiap dana. */
function jurnalSemuaSeimbang(): bool
{
    return DB::query()->fromSub(DB::table('jurnal_baris')->groupBy('jurnal_id', 'dana')->havingRaw('SUM(debit) <> SUM(kredit)')->select('jurnal_id'), 't')->count() === 0;
}

/**
 * Token REST API v1 untuk tes (D-120). `$skop` null = semua skop; `$attr` boleh memuat `expires_at` dan kolom token lain
 * (mis. `ip_diizinkan`). Mengembalikan nilai Bearer (`id|nqt_…`).
 *
 * @param  list<string>|null  $skop
 * @param  array<string, mixed>  $attr
 */
function tokenUji(User $pemilik, ?array $skop = null, array $attr = []): string
{
    $baru = $pemilik->createToken('uji', $skop ?? Skop::kode(), $attr['expires_at'] ?? now()->addDay());
    if (array_diff_key($attr, ['expires_at' => true]) !== []) {
        $baru->accessToken->forceFill(array_diff_key($attr, ['expires_at' => true]))->save();
    }

    return $baru->plainTextToken;
}

/** Nyalakan driver AI `fake` sebagai satu-satunya penyedia (Fase 12, luring). */
function aiPalsu(): void
{
    config(['nuqth_ai.urutan_bawaan' => ['fake']]);
    PenyediaPalsu::reset();
}

/**
 * Token agent MCP uji (Fase 12). Mengembalikan [model, nilai polos `nqa_…`].
 *
 * @param  list<string>  $skop
 * @param  array<string, mixed>  $attr
 * @return array{0: AgentToken, 1: string}
 */
function tokenAgent(User $pj, array $skop, array $attr = []): array
{
    $polos = AgentToken::buatNilai();
    $token = AgentToken::query()->create([
        'nama' => 'Agent Uji', 'token_hash' => AgentToken::hash($polos), 'awalan' => substr($polos, 0, 10), 'penanggung_jawab_id' => $pj->id,
        'skop' => $skop, 'risiko_maks' => 'R1', 'kuota_panggilan_harian' => 500, 'kuota_tulis_harian' => 50, 'kedaluwarsa_pada' => now()->addDays(30),
        ...$attr,
    ]);

    return [$token, $polos];
}

/** Pasang konteks token agent untuk uji `PondokServer::tool()` (middleware HTTP tidak berjalan di sana). */
function sebagaiAgent(AgentToken $token): AgentKonteks
{
    $konteks = AgentKonteks::dariToken($token->fresh() ?? $token, '127.0.0.1');
    AgentKonteks::pasang($konteks);

    return $konteks;
}

/**
 * Structured content hasil tool MCP (format §13.8).
 *
 * @return array<string, mixed>
 */
function hasilMcp(McpTestResponse $r): array
{
    return (fn (): array => $this->structuredContent() ?? [])->call($r);
}

/** Semua skop agent kecuali polling notifikasi (khusus aplikasi seluler). @return list<string> */
function semuaSkopAgent(): array
{
    return array_values(array_diff(Skop::kode(), ['notifikasi:poll']));
}

/** Kelas tool menurut nama MCP-nya. @return class-string<AgentTool> */
function kelasTool(string $nama): string
{
    return collect(PondokServer::TOOLS)->firstOrFail(fn (string $k): bool => app($k)->name() === $nama);
}

/** Panggil tool dengan konteks token terpasang. @param array<string, mixed> $arg @return array<string, mixed> */
function panggilTool(string $nama, array $arg = []): array
{
    return hasilMcp(PondokServer::tool(kelasTool($nama), $arg));
}

/*
|--------------------------------------------------------------------------
| Helper Tahap 12B (dua rombel & kurikulum)
|--------------------------------------------------------------------------
*/

/**
 * Unit TMI + SMK dengan tahun ajaran masing-masing (nama sama, id berbeda) dan tiga rombel: 4 TMI A, 1 Int A, X TKJ 1.
 *
 * @return array{tmi: Unit, smk: Unit, biasa: Kelas, intensif: Kelas, formal: Kelas}
 */
function duaJalurUji(): array
{
    $tmi = unit('TMI', 'tmi');
    $smk = unit('SMK', 'smk');

    return [
        'tmi' => $tmi,
        'smk' => $smk,
        'biasa' => kelasUji($tmi, nama: '4 TMI A', tingkat: 4),
        'intensif' => kelasUji($tmi, nama: '1 Int A', tingkat: 1, attrs: ['program' => ProgramTmi::Intensif]),
        'formal' => kelasUji($smk, nama: 'X TKJ 1', tingkat: 10),
    ];
}

function mapelRumpun(Unit $unit, RumpunMapel $rumpun, string $kode, array $attrs = []): Mapel
{
    return Mapel::query()->create([
        'unit_id' => $unit->id,
        'kode' => $kode,
        'nama' => "Mapel {$kode}",
        'kelompok' => match ($rumpun) {
            RumpunMapel::KepesantrenanTmi => KelompokMapel::Diniyah,
            RumpunMapel::UmumTerintegrasi => KelompokMapel::Umum,
            RumpunMapel::KejuruanFormal => KelompokMapel::Kejuruan,
        },
        'rumpun' => $rumpun,
        'kkm' => 70,
        'bahasa_pengantar' => BahasaPengantar::Indonesia,
        'urutan' => 1,
        ...$attrs,
    ]);
}

/** Slot jadwal lengkap (mapel, pengampu, jam) di satu kelas. */
function slotUji(Kelas $kelas, Mapel $mapel, string $mulai, string $selesai, int $hari = 1, ?Pegawai $guru = null): Jadwal
{
    static $urut = 100;
    $jam = JamPelajaran::query()->where('unit_id', $kelas->unit_id)->where('mulai', $mulai.':00')->first() ?? jamUji($kelas->unit, ++$urut, $mulai, $selesai);
    $mk = MapelKelas::query()->firstOrCreate(['kelas_id' => $kelas->id, 'mapel_id' => $mapel->id], ['pegawai_id' => $guru?->id, 'jam_per_minggu' => 2]);

    return Jadwal::query()->create(['kelas_id' => $kelas->id, 'mapel_kelas_id' => $mk->id, 'hari' => $hari, 'jam_pelajaran_id' => $jam->id]);
}

/* ---------- CBT mesin baru (Tahap 12C-1) ---------- */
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
function jadwalCbt(BankSoal $bank, array $kelas, array $sesi = ['08:00'], array $ubah = [], ?Actor $actor = null): Ujian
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

/** Tambah satu soal untuk tiap tipe; id soal per tipe. Teks "RAHASIA" hanya ada di kunci/rubrik/pembahasan.
 * @return array{pg: int, pg_kompleks: int, bs: int, menjodohkan: int, esai: int} */
function soalLima(BankSoal $bank): array
{
    $opsi = fn (string ...$t): array => array_map(fn (int $i): array => ['k' => chr(65 + $i), 't' => $t[$i]], array_keys($t));
    $isi = [
        'pg' => [$opsi('satu', 'dua', 'tiga', 'empat'), 'C'],
        'pg_kompleks' => [$opsi('wudhu', 'tayamum', 'tidur', 'makan'), ['A', 'B']],
        'bs' => [[['k' => '1', 't' => 'Shalat wajib'], ['k' => '2', 't' => 'Riba halal']], ['1' => 'B', '2' => 'S']],
        'menjodohkan' => [['kiri' => [['k' => '1', 't' => 'كتاب'], ['k' => '2', 't' => 'قلم']], 'kanan' => [['k' => 'a', 't' => 'buku'], ['k' => 'b', 't' => 'pena'], ['k' => 'c', 't' => 'meja']]], ['1' => 'a', '2' => 'b']],
        'esai' => [null, ['rubrik' => '<p>RAHASIA rubrik</p>', 'kata_kunci' => [['k' => ['rahasiakata', 'niat'], 'b' => 1], ['k' => ['wudhu'], 'b' => 1]]]],
    ];

    return array_map(fn (string $jenis): int => jalankan(SimpanSoalBank::class, Actor::system(), [
        'bank_soal_id' => $bank->id, 'jenis' => $jenis, 'pertanyaan' => "<p>Tanya {$jenis}</p>", 'opsi_json' => $isi[$jenis][0], 'kunci_json' => $isi[$jenis][1],
        'bobot' => 2, 'pembahasan' => '<p>RAHASIA pembahasan</p>',
    ])->data['id'], array_combine(array_keys($isi), array_keys($isi)));
}

/** Satu santri, jadwal aktif 15 Des 08.00 (durasi 60, telat 15), jam uji 08.05. @param  array<string, mixed>  $ubah
 * @return array{ujian: Ujian, peserta: UjianPeserta, santri: Santri, bank: BankSoal, soal: array<string, int>, jalur: array<string, mixed>} */
function siapUjian(array $ubah = [], array $sesi = ['08:00']): array
{
    hariUji('2026-12-14 08:00:00');
    $j = duaJalurUji();
    $santri = santriUji($j['tmi'], $j['biasa']);
    $bank = bankUntuk([$j['biasa']], RumpunMapel::KepesantrenanTmi, 'FIQ', 0);
    $soal = soalLima($bank);
    $ujian = jadwalCbt($bank, [$j['biasa']], $sesi, $ubah);
    aktifkan($ujian);
    hariUji('2026-12-15 08:05:00');

    return ['ujian' => $ujian->refresh(), 'peserta' => UjianPeserta::query()->where('ujian_id', $ujian->id)->sole(), 'santri' => $santri, 'bank' => $bank, 'soal' => $soal, 'jalur' => $j];
}

/** Jalankan Action peserta sebagai peserta itu sendiri. @param  array<string, mixed>  $input */
function sbgPeserta(UjianPeserta $p, string $action, array $input = []): ActionResult
{
    return app(ActionRunner::class)->run(app($action), Actor::pesertaUjian($p->id), ['peserta_id' => $p->id, ...$input]);
}

/** Mulai ujian dengan token yang sedang berlaku; mengembalikan resume_key. */
function mulaiUjian(UjianPeserta $p): string
{
    return sbgPeserta($p, MulaiUjian::class, ['token' => TokenCbt::kini($p->ujian)['token'] ?? null])->data['resume_key'];
}

/** Jawaban (kunci asli) → kode tampil seperti yang dikirim browser. @param  array<int, mixed>  $jawaban
 * @return array<int, mixed> */
function kodeTampil(UjianPeserta $p, array $jawaban): array
{
    $butir = array_column($p->refresh()->urutan_soal_json, null, 'id');

    return collect($jawaban)->map(fn (mixed $j, int $id): mixed => UrutanBeku::keBrowser($butir[$id], $j))->all();
}

/*
|--------------------------------------------------------------------------
| Helper Tahap 12C-2 (ujian tulis & lisan)
|--------------------------------------------------------------------------
*/

/** Event ujian tulis pondok di rombel biasa, 14–19 Des 2026 (Senin–Sabtu). */
function eventTulisUji(array $j, array $ganti = []): UjianEvent
{
    $id = jalankan(SimpanEvent::class, Actor::system(), [
        'unit_id' => $j['tmi']->id, 'tahun_ajaran_id' => $j['biasa']->tahun_ajaran_id, 'semester' => 1, 'jenis_ujian' => 'PAS', 'nama' => 'PAS Ganjil',
        'moda_utama' => 'tulis', 'jalur' => 'pondok_tmi', 'tanggal_mulai' => '2026-12-14', 'tanggal_selesai' => '2026-12-19', 'kelas_ids' => [$j['biasa']->id], ...$ganti,
    ])->data['id'];

    return UjianEvent::query()->withoutGlobalScopes()->findOrFail($id);
}

/** Mapel kepesantrenan berkesukaran tertentu yang diajarkan di rombel biasa. */
function mapelTulisUji(array $j, string $kode, string $kesukaran, array $attrs = []): Mapel
{
    $mapel = mapelRumpun($j['tmi'], RumpunMapel::KepesantrenanTmi, $kode, ['kesukaran' => $kesukaran, ...$attrs]);
    MapelKelas::query()->create(['kelas_id' => $j['biasa']->id, 'mapel_id' => $mapel->id, 'jam_per_minggu' => 2]);

    return $mapel;
}

/* Tahap 12C-2: event tulis siap hari-H (peserta TMI biasa, dua ruang 1×2, satu jadwal FQH 15 Des sesi 1). */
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

/** Berkas .xlsx sementara di disk impor nilai (Tahap 12C-2). */
function xlsxUji(array $baris): string
{
    $path = ImporNilaiTulis::SEMENTARA.'/uji-'.uniqid().'.xlsx';
    Storage::disk(ImporNilaiTulis::DISK)->makeDirectory(ImporNilaiTulis::SEMENTARA);
    $w = new Writer;
    $w->openToFile(Storage::disk(ImporNilaiTulis::DISK)->path($path));

    foreach ($baris as $b) {
        $w->addRow(Row::fromValues($b));
    }

    $w->close();

    return $path;
}

/** Event lisan: 3 putra + 2 putri di rombel biasa TMI, dua mata uji berpengampu, template 2 aspek. */
function lisanUji(): array
{
    hariUji();
    $j = duaJalurUji();
    foreach (['L', 'L', 'L', 'P', 'P'] as $jk) {
        santriUji($j['tmi'], $j['biasa'], ['jk' => $jk]);
    }

    $event = eventTulisUji($j, ['moda_utama' => 'lisan', 'nama' => 'Syafahi Ganjil']);
    $mapel = [];
    foreach (['QRN' => 'Ustadz Quran', 'NHW' => 'Ustadzah Nahwu'] as $kode => $nama) {
        $m = mapelRumpun($j['tmi'], RumpunMapel::KepesantrenanTmi, $kode);
        $u = ustadzUji($j['tmi'], $nama);
        $u->update(['jk' => $kode === 'NHW' ? 'P' : 'L']);
        MapelKelas::query()->create(['kelas_id' => $j['biasa']->id, 'mapel_id' => $m->id, 'pegawai_id' => $u->id, 'jam_per_minggu' => 2]);
        $mapel[$kode] = $m;
    }

    jalankan(DaftarkanPesertaEvent::class, Actor::system(), ['ujian_event_id' => $event->id]);
    $tpl = jalankan(SimpanTemplateLisan::class, Actor::system(), ['unit_id' => $j['tmi']->id, 'nama' => 'Syafahi Quran', 'bahasa' => 'ar', 'skala_min' => 3, 'skala_maks' => 8,
        'aspek' => [['kode' => 'lancar', 'nama' => 'Kelancaran', 'nama_arab' => 'الطلاقة'], ['kode' => 'tajwid', 'nama' => 'Tajwid']],
        'predikat' => [['min' => 0, 'nama' => 'Kurang'], ['min' => 7, 'nama' => 'Baik']]])->data['id'];

    return ['j' => $j, 'event' => $event, 'mapel' => $mapel, 'tpl' => $tpl];
}

/** Event lisan berlangsung hari ini: pos A-01 (putra) dan A-02 (putri), satu putaran, penguji terisi + santri senior. */
function lisanJalanUji(): array
{
    $s = lisanUji();
    $e = $s['event']->id;
    $sys = Actor::system();
    jalankan(AturUjianLisan::class, $sys, ['ujian_event_id' => $e, 'hari' => ['2026-12-14'], 'jeda_menit' => 2, 'slot' => [['mulai' => '07:30', 'selesai' => '11:00']]]);
    foreach (['L', 'P'] as $jk) {
        jalankan(SimpanPosLisan::class, $sys, ['ujian_event_id' => $e, 'mapel_id' => $s['mapel']['QRN']->id, 'jk' => $jk,
            'maks_penguji' => 2, 'menit' => 10, 'per_giliran' => 1, 'ujian_lisan_template_id' => $s['tpl']]);
    }
    jalankan(SusunKelompok::class, $sys, ['ujian_event_id' => $e, 'ukuran' => 5]);
    jalankan(SusunRotasi::class, $sys, ['ujian_event_id' => $e]);
    jalankan(SusunPengujiOtomatis::class, $sys, ['ujian_event_id' => $e]);

    $posA = UjianLisanPos::query()->where('kode', 'A-01')->firstOrFail();
    $senior = santriUji($s['j']['tmi'], null, ['jk' => 'L', 'nama' => 'Senior Penguji']);
    $akunSenior = pengguna('santri', [$s['j']['tmi']], ['name' => 'Senior Penguji']);
    $senior->forceFill(['user_id' => $akunSenior->id])->save();
    jalankan(SimpanPenguji::class, $sys, ['ujian_event_id' => $e, 'ujian_lisan_pos_id' => $posA->id, 'tanggal' => '2026-12-14', 'peran' => 'anggota', 'santri_id' => $senior->id]);
    $s['event']->forceFill(['status' => 'berlangsung'])->save();

    $majelis = UjianLisanMajelis::query()->where('ujian_lisan_pos_id', $posA->id)->firstOrFail();
    $ketua = User::query()->where('name', 'Ustadz Quran')->firstOrFail();

    return [...$s, 'posA' => $posA, 'majelis' => $majelis, 'ketua' => $ketua, 'senior' => $akunSenior,
        'giliran' => UjianLisanGiliran::query()->where('ujian_lisan_majelis_id', $majelis->id)->with('peserta.santri')->orderBy('posisi')->get()];
}

/*
|--------------------------------------------------------------------------
| KHS & Rapor Pondok (Tahap 12D-1)
|--------------------------------------------------------------------------
*/

/** Komponen nilai bawaan unit (kode => id). */
function komponenBawaan(int $unitId): array
{
    foreach (KomponenNilai::BAWAAN as $i => $k) {
        KomponenNilai::query()->firstOrCreate(['unit_id' => $unitId, 'kode' => $k['kode']], [...$k, 'urutan' => $i + 1, 'is_aktif' => true]);
    }

    return KomponenNilai::query()->where('unit_id', $unitId)->pluck('id', 'kode')->map(fn ($id): int => (int) $id)->all();
}

/** Rombel pondok berisi dua santri + satu mapel kepesantrenan. */
function khsKelas(): array
{
    hariUji();
    $j = duaJalurUji();
    $s = [santriUji($j['tmi'], $j['biasa'], ['nama' => 'Ahmad']), santriUji($j['tmi'], $j['biasa'], ['nama' => 'Budi'])];
    $mapel = mapelRumpun($j['tmi'], RumpunMapel::KepesantrenanTmi, 'IML', ['nama' => "Al-Imla'"]);
    $mk = MapelKelas::query()->create(['kelas_id' => $j['biasa']->id, 'mapel_id' => $mapel->id, 'jam_per_minggu' => 2]);

    return ['j' => $j, 'santri' => $s, 'mk' => $mk, 'komponen' => komponenBawaan($j['tmi']->id)];
}

function isiKhs(array $k, int $santri, array $angka): void
{
    $entri = [];

    foreach ($angka as $kode => $n) {
        $entri[] = ['santri_id' => $k['santri'][$santri]->id, 'komponen_nilai_id' => $k['komponen'][$kode], 'angka' => $n];
    }

    jalankan(SimpanNilai::class, Actor::system(), ['mapel_kelas_id' => $k['mk']->id, 'semester' => 1, 'entri' => $entri]);
}

/** Jumlah halaman berkas PDF hasil DomPDF. */
function halamanPdf(string $pdf): int
{
    return (int) preg_match_all('#/Type /Page\b#', $pdf);
}

/* ---------- Transkrip & ijazah (Tahap 12D-2) ---------- */
/**
 * Santri lulus dengan rapor terbit per semester. $tahun: tahun mulai → tingkat; $nilai(mapel ke-, indeks) → angka|null.
 *
 * @param  array<int, int>  $tahun
 * @param  list<Mapel>  $mapel
 */
function lulusanUji(Unit $unit, array $tahun, array $mapel, ?ProgramTmi $program = null, ?Santri $santri = null, ?Closure $nilai = null): Santri
{
    $santri ??= santriUji($unit, null, ['nama' => 'Ahmad Fauzan Hidayat', 'nama_arab' => 'أحمد فوزان', 'nisn' => '0081234567', 'tempat_lahir' => 'Bogor', 'tanggal_lahir' => '2008-05-17', 'status' => StatusSantri::Lulus]);
    $nilai ??= fn (int $m, int $i): float => 80.0 + $m;
    $ke = 0;

    foreach ($tahun as $t => $tingkat) {
        $ta = TahunAjaran::query()->firstOrCreate(['unit_id' => $unit->id, 'nama' => $t.'/'.($t + 1)], ['mulai' => "{$t}-07-13", 'selesai' => ($t + 1).'-06-20', 'semester_aktif' => Semester::Genap, 'is_aktif' => false]);
        $kelas = Kelas::query()->where('tahun_ajaran_id', $ta->id)->where('tingkat', $tingkat)->where('program', $program?->value)->first() ?? kelasUji($unit, $ta, "{$tingkat}Z".$program?->value, $tingkat, ['program' => $program]);
        KelasSantri::query()->create(['kelas_id' => $kelas->id, 'santri_id' => $santri->id, 'tahun_ajaran_id' => $ta->id, 'mulai' => "{$t}-07-13", 'selesai' => ($t + 1).'-06-20',
            'status' => $t === array_key_last($tahun) ? StatusKelasSantri::Lulus : StatusKelasSantri::Naik]);

        foreach ([1, 2] as $smt) {
            $ke++;
            $isi = [];

            foreach ($mapel as $m => $mp) {
                $isi[] = ['mapel_id' => $mp->id, 'nama' => $mp->nama, 'nama_arab' => null, 'kelompok' => $mp->kelompok->value, 'bidang' => null, 'kkm' => 70, 'nilai' => $nilai($m, $ke)];
            }

            Rapor::query()->create(['santri_id' => $santri->id, 'kelas_id' => $kelas->id, 'unit_id' => $unit->id, 'tahun_ajaran_id' => $ta->id, 'semester' => $smt, 'template' => 'nasional', 'status' => 'terbit',
                'nomor' => "UJI-{$santri->id}-{$unit->id}-{$t}-{$smt}", 'data' => ['mapel' => $isi, 'rata' => null]]);
        }
    }

    return $santri;
}

/**
 * Komponen Ujian Praktik unit (D-187): kode → atribut pengganti.
 *
 * @param  array<string, array<string, mixed>>  $komponen
 * @return array<string, int> kode → id
 */
function komponenPraktikUji(Unit $unit, array $komponen): array
{
    $baris = [];

    foreach ($komponen as $kode => $attrs) {
        $baris[] = ['kode' => $kode, 'nama_id' => "Praktik {$kode}", 'nama_ar' => 'عملية التدريس', 'nama_en' => "Practice {$kode}", 'kkm' => 70, 'urutan' => count($baris) + 1,
            'aktif' => true, 'wajib_lulus' => true, 'masuk_kumulatif' => true, ...$attrs];
    }

    jalankan(SimpanKomponenUjianPraktik::class, Actor::system(), ['unit_id' => $unit->id, 'komponen' => $baris]);

    return KomponenUjianPraktik::query()->withoutGlobalScopes()->where('unit_id', $unit->id)->pluck('id', 'kode')->all();
}

/** Rombel kelas akhir pondok santri ini; mapel didaftarkan supaya Niha'i bisa diisi. */
function kelasAkhirUji(Santri $santri, array $mapel): Kelas
{
    $kelas = Kelas::query()->withoutGlobalScopes()->where('tipe_rombel', 'pondok_tmi')->where('tingkat', 6)
        ->whereIn('id', KelasSantri::query()->where('santri_id', $santri->id)->select('kelas_id'))->firstOrFail();

    foreach ($mapel as $m) {
        MapelKelas::query()->firstOrCreate(['kelas_id' => $kelas->id, 'mapel_id' => $m->id], ['jam_per_minggu' => 2]);
    }

    return $kelas;
}

/*
|--------------------------------------------------------------------------
| Helper Tahap 12E-1 (Analisis Potensi). Dipakai lintas berkas, jadi harus di sini (tes paralel memuat berkas terpisah).
|--------------------------------------------------------------------------
*/

function dataKm(): array
{
    static $d = null;

    return $d ??= json_decode((string) file_get_contents(__DIR__.'/../database/data/km_master_data.json'), true);
}

const BAND_UJI = [['batas_atas' => 30, 'label' => 'Rendah'], ['batas_atas' => 60, 'label' => 'Sedang'], ['batas_atas' => 80, 'label' => 'Tinggi'], ['batas_atas' => 100, 'label' => 'Sangat Tinggi']];

/** Masukan mesin untuk 80 butir KM asli. */
function masukanKm(array $jawaban, array $ganti = []): array
{
    $d = dataKm();

    return [
        'metode' => 'HITUNG_YA', 'skala' => 'YA_TIDAK', 'jenis' => 'KM', 'ambang' => 70, 'fallback' => true, 'min_detik' => 120,
        'dimensi' => array_values(array_filter($d['dimensi'], fn ($x) => $x['instrumen_id'] === 'KM' && $x['aktif'])),
        'butir' => array_map(fn ($i) => ['id' => $i['item_id'], 'kode_dimensi' => $i['kode_dimensi']], array_values(array_filter($d['item'], fn ($i) => $i['instrumen_id'] === 'KM' && $i['aktif']))),
        'jawaban' => $jawaban, 'kategori' => BAND_UJI, ...$ganti,
    ];
}

/** Jawab Ya sebanyak n butir pertama per dimensi. */
function jawabKm(array $ya): array
{
    $hitung = [];
    $j = [];

    foreach (dataKm()['item'] as $i) {
        if ($i['instrumen_id'] === 'KM' && $i['aktif']) {
            $hitung[$i['kode_dimensi']] = ($hitung[$i['kode_dimensi']] ?? 0) + 1;
            $j[$i['item_id']] = $hitung[$i['kode_dimensi']] <= ($ya[$i['kode_dimensi']] ?? 0) ? 1 : 0;
        }
    }

    return $j;
}

/** Butir KM asli memakai kode_butir yang sama dengan item_id di data master, jadi `jawabKm()` berlaku untuk mesin dan DB. */
function sesiKmUji(Unit $unit, array $kelas, array $ganti = [], string $instrumen = 'KM'): PotensiSesi
{
    app(PotensiMasterSeeder::class)->run();
    $i = PotensiInstrumen::query()->withoutGlobalScopes()->where('kode', $instrumen)->firstOrFail();

    return PotensiSesi::query()->create([
        'unit_id' => $unit->id, 'tahun_ajaran_id' => $kelas[0]->tahun_ajaran_id, 'semester' => Semester::Ganjil, 'instrumen_id' => $i->id, 'responden' => $i->responden,
        'nama' => "Sesi {$instrumen}", 'kelas_ids' => array_map(fn (Kelas $k): int => $k->id, $kelas), 'acak_soal' => true, 'tampil_hasil' => true, 'status' => StatusSesiPotensi::Aktif, ...$ganti,
    ]);
}

/** Santri mengisi sampai selesai lewat Action asli. */
function isiKmUji(PotensiSesi $sesi, Santri $santri, array $ya, ?Actor $actor = null): PotensiHasil
{
    $actor ??= Actor::system();
    $lembar = jalankan(MulaiLembarPotensi::class, $actor, ['sesi_id' => $sesi->id, 'santri_id' => $santri->id])->data['lembar_id'];
    $id = jalankan(SelesaikanLembarPotensi::class, $actor, ['lembar_id' => $lembar, 'jawaban' => jawabUntuk($sesi, $ya)])->data['hasil_id'];

    return PotensiHasil::query()->withoutGlobalScopes()->findOrFail($id);
}

/** Jawab Ya sebanyak n butir pertama per dimensi untuk instrumen apa pun. */
function jawabUntuk(PotensiSesi $sesi, array $ya): array
{
    $hitung = $j = [];

    foreach ($sesi->instrumen->butirPakai() as $b) {
        $hitung[$b->kode_dimensi] = ($hitung[$b->kode_dimensi] ?? 0) + 1;
        $j[$b->kode_butir] = $hitung[$b->kode_dimensi] <= ($ya[$b->kode_dimensi] ?? 0) ? 1 : 0;
    }

    return $j;
}

/** Santri dengan akun Portal. */
function santriAkun(Unit $unit, Kelas $kelas, array $attrs = []): Santri
{
    return santriUji($unit, $kelas, ['user_id' => pengguna('santri')->id, ...$attrs]);
}

/** Persetujuan wali lewat formulir kertas untuk asesmen lanjutan (12E-2). */
function setujuiUji(Santri $santri, array $cakupan = ['EQ', 'SQ', 'IQ', 'PENALARAN']): void
{
    Storage::disk('local')->put('potensi/persetujuan/uji.pdf', "%PDF-1.4\n%uji\n%%EOF");
    jalankan(SimpanPersetujuanPotensi::class, Actor::system(), ['santri_id' => $santri->id, 'cakupan' => $cakupan, 'cara' => 'FORMULIR_KERTAS', 'bukti_path' => 'potensi/persetujuan/uji.pdf']);
}

/** Jawaban Likert: `$nilai[kode dimensi]` = nilai skala 1–4 sesudah butir negatif dibalik. */
function jawabLikertUji(PotensiSesi $sesi, array $nilai, int $bawaan = 3): array
{
    return $sesi->instrumen->butirPakai()->mapWithKeys(function (PotensiButir $b) use ($nilai, $bawaan): array {
        $v = $nilai[$b->kode_dimensi] ?? $bawaan;

        return [$b->kode_butir => $b->arah === 'NEGATIF' ? 5 - $v : $v];
    })->all();
}

/** Isi EQ, EQ_WALI, SQ, atau penalaran sampai selesai lewat Action asli. */
function isiLembarUji(PotensiSesi $sesi, Santri $santri, array $jawaban, ?Actor $actor = null): PotensiHasil
{
    $actor ??= Actor::system();
    $lembar = jalankan(MulaiLembarPotensi::class, $actor, ['sesi_id' => $sesi->id, 'santri_id' => $santri->id])->data['lembar_id'];
    $id = jalankan(SelesaikanLembarPotensi::class, $actor, ['lembar_id' => $lembar, 'jawaban' => $jawaban, 'tetap_kirim' => true])->data['hasil_id'];

    return PotensiHasil::query()->withoutGlobalScopes()->findOrFail($id);
}

/** Akun wali yang terhubung dengan santri ini. */
function waliUji(Santri $santri): Actor
{
    $u = pengguna('wali_santri');
    Wali::query()->create(['user_id' => $u->id, 'nama' => 'Bapak Uji', 'hubungan' => 'ayah'])->santri()->attach($santri->id, ['hubungan' => 'ayah']);

    return Actor::fromUser($u);
}

/** Hasil IQ psikolog lewat Action asli; mengembalikan id. Ringkasan null = belum diverifikasi. */
function iqUji(Santri $santri, Actor $konselor, int $skor = 137, ?string $ringkasan = 'Ananda cepat memahami pola dan nyaman dengan contoh nyata.'): int
{
    $path = 'potensi/iq-unggahan/'.Str::random(8).'.pdf';
    Storage::disk('local')->put($path, "%PDF-1.4\n%laporan-asli-psikolog\n%%EOF");
    $id = jalankan(InputIqEksternal::class, $konselor, ['santri_id' => $santri->id, 'lampiran_path' => $path, 'tanggal_tes' => '2026-08-01', 'alat_tes' => 'CFIT 3A', 'skor_iq' => $skor,
        'klasifikasi_iq' => 'Klasifikasi Rahasia Uji', 'aspek_iq' => [['nama' => 'Daya tangkap', 'nilai' => 'Aspek Rahasia Uji']], 'rekomendasi_psikolog' => 'Rekomendasi Rahasia Uji', 'psikolog_nama' => 'Psikolog Uji'])->data['iq_id'];

    if ($ringkasan !== null) {
        jalankan(VerifikasiIqEksternal::class, $konselor, ['iq_id' => $id, 'ringkasan_untuk_wali_kelas' => $ringkasan]);
    }

    return $id;
}

/**
 * Outlet barang siap pakai (Tahap 12F-1): toko + dua produk berstok lewat pembelian asli.
 *
 * @return array{unit: Unit, bendahara: User, kasir: User, toko: int, roti: int, air: int}
 */
function tokoUji(): array
{
    coaUji();
    $unit = unit('TMI', 'tmi');
    $bendahara = pengguna('bendahara');
    $kasir = pengguna('kasir_koperasi', [$unit]);
    $toko = jalankan(SimpanOutlet::class, $bendahara, ['kode' => 'KOP', 'nama' => 'Koperasi Putra', 'tipe' => 'barang', 'unit_id' => $unit->id, 'akun_kas_id' => akunUji('1111')->id])->data['id'];
    $roti = jalankan(SimpanProduk::class, $bendahara, ['outlet_id' => $toko, 'kode' => 'RT01', 'barcode' => '8991234567890', 'nama' => 'Roti cokelat', 'harga_jual' => 5_000])->data['id'];
    $air = jalankan(SimpanProduk::class, $bendahara, ['outlet_id' => $toko, 'kode' => 'AIR', 'nama' => 'Air mineral', 'harga_jual' => 4_000])->data['id'];
    jalankan(BeliStok::class, $bendahara, ['produk_id' => $roti, 'qty' => 20, 'harga_satuan' => 3_000]);
    jalankan(BeliStok::class, $bendahara, ['produk_id' => $air, 'qty' => 20, 'harga_satuan' => 2_000]);

    return compact('unit', 'bendahara', 'kasir', 'toko', 'roti', 'air');
}

/** Isi saldo belanja santri lewat top-up terverifikasi. */
function isiSaldoUji(Santri $santri, int $jumlah = 100_000): void
{
    $t = jalankan(AjukanTopup::class, Actor::system(), ['santri_id' => $santri->id, 'jumlah' => $jumlah, 'metode' => 'transfer', 'tanggal_transfer' => now()->toDateString()]);
    jalankan(VerifikasiTopup::class, Actor::system(), ['id' => $t->data['id'], 'setujui' => true, 'akun_kas_id' => akunUji('1112')->id]);
}

/** Ajukan pembatalan lalu setujui lewat pejabat lain. */
function batalkanUji(string $tipe, int $id, User $pengaju, ?User $pemutus = null): ActionResult
{
    $pid = jalankan(AjukanPembatalan::class, $pengaju, ['subjek_type' => $tipe, 'subjek_id' => $id, 'alasan' => 'Salah catat di kasir uji'])->data['persetujuan_id'];

    return jalankan(PutuskanPersetujuan::class, $pemutus ?? pengguna('mudir'), ['id' => $pid, 'keputusan' => 'setujui']);
}

/*
|--------------------------------------------------------------------------
| Helper Tahap 12G-1 (organisasi & SOP)
|--------------------------------------------------------------------------
*/

/**
 * Struktur tingkat pondok lewat Action: 2 divisi, 3 jabatan, masa khidmat aktif, dan 2 pegawai tanpa penugasan.
 *
 * @return array{sekretaris: User, unit: Unit, masa: int, divisi: array<string, int>, jabatan: array<string, int>, pegawai: list<Pegawai>}
 */
function organisasiUji(): array
{
    hariUji('2026-08-03 08:00:00');
    $unit = unit();
    $sekretaris = pengguna('kesekretariatan', attributes: ['name' => 'Sekretaris Pondok']);
    $id = fn (string $aksi, array $input): int => (int) jalankan($aksi, $sekretaris, $input)->data['id'];

    $divisi = ['pimpinan' => $id(SimpanDivisi::class, ['nama' => 'Pimpinan Pondok', 'urutan' => 1]), 'pendidikan' => $id(SimpanDivisi::class, ['nama' => 'Pendidikan', 'urutan' => 2])];
    $pimpinan = $id(SimpanStrukturOrganisasi::class, ['divisi_id' => $divisi['pimpinan'], 'jabatan' => 'Pimpinan', 'urutan' => 1]);
    $direktur = $id(SimpanStrukturOrganisasi::class, ['divisi_id' => $divisi['pendidikan'], 'jabatan' => 'Direktur TMI', 'atasan_id' => $pimpinan, 'urutan' => 1]);
    $staf = $id(SimpanStrukturOrganisasi::class, ['divisi_id' => $divisi['pendidikan'], 'jabatan' => 'Staf TMI', 'atasan_id' => $direktur, 'formasi' => 2, 'urutan' => 2]);
    $masa = $id(SimpanMasaKhidmat::class, ['nama' => '2026/2027', 'mulai_at' => '2026-07-06', 'selesai_at' => '2027-06-30']);
    jalankan(AktifkanMasaKhidmat::class, $sekretaris, ['masa_khidmat_id' => $masa]);

    return ['sekretaris' => $sekretaris, 'unit' => $unit, 'masa' => $masa, 'divisi' => $divisi, 'jabatan' => ['pimpinan' => $pimpinan, 'direktur' => $direktur, 'staf' => $staf],
        'pegawai' => [ustadzUji($unit, 'Ust. Salman'), ustadzUji($unit, 'Ust. Hudzaifah')]];
}

/** @param  array{sekretaris: User, masa: int, jabatan: array<string, int>}  $o */
function tugaskanUji(array $o, string $jabatan, Pegawai $pegawai): int
{
    return (int) jalankan(TugaskanPengurus::class, $o['sekretaris'], ['masa_khidmat_id' => $o['masa'], 'struktur_organisasi_id' => $o['jabatan'][$jabatan], 'pegawai_id' => $pegawai->id])->data['id'];
}

/** Logo PNG kecil; huruf berbeda = isi berbeda. */
function logoUji(string $huruf): string
{
    return (string) base64_decode(substr(MonogramPdf::dataUri($huruf), strlen('data:image/png;base64,')));
}

/* ---------- Surat resmi (Tahap 12G-2) ---------- */
/**
 * organisasiUji + Pimpinan (penandatangan), Hudzaifah sebagai Direktur dan Staf (rangkap), satu posisi staf kosong.
 *
 * @return array<string, mixed>
 */
function suratResmiUji(): array
{
    Storage::fake('local');
    $o = organisasiUji();
    $o['mudir'] = pengguna('mudir', attributes: ['name' => 'Pimpinan Pondok']);
    $o['pimpinan'] = ustadzUji($o['unit'], 'Ust. Pimpinan');
    [$salman, $hudzaifah] = $o['pegawai'];
    tugaskanUji($o, 'pimpinan', $o['pimpinan']);
    tugaskanUji($o, 'direktur', $hudzaifah);
    tugaskanUji($o, 'staf', $hudzaifah);
    jalankan(SimpanProfilSurat::class, $o['sekretaris'], ['kode_surat_lembaga' => 'PPTDA', 'lembaga' => 'Pondok Uji', 'yayasan' => 'Yayasan Uji', 'alamat' => 'Jalan Uji 1', 'kota' => 'Kota Uji', 'penandatangan_pegawai_id' => $o['pimpinan']->id, 'penandatangan_jabatan' => 'Pimpinan']);
    $o['salman'] = $salman;
    $o['hudzaifah'] = $hudzaifah;

    return $o;
}

/** @param  array<string, mixed>  $o */
function sahkanUji(array $o, int $id, ?User $pengaju = null, ?User $pengesah = null): SuratKeluar
{
    jalankan(AjukanSurat::class, $pengaju ?? $o['sekretaris'], ['surat_keluar_id' => $id]);
    $h = jalankan(SahkanSurat::class, $pengesah ?? $o['mudir'], ['surat_keluar_id' => $id]);
    expect($h->isOk())->toBeTrue((string) $h->message);

    return SuratKeluar::query()->withoutGlobalScopes()->findOrFail($id);
}

/** @param  array<string, mixed>  $o */
function skUji(array $o, array $isi = []): SuratKeluar
{
    $id = (int) jalankan(SimpanSuratResmi::class, $o['sekretaris'], ['jenis_surat' => 'sk_pengurus', 'masa_khidmat_id' => $o['masa'], 'tanggal' => '2026-07-06', 'rincian' => ['tanggal_rapat' => '2026-06-30'], ...$isi])->data['id'];

    return sahkanUji($o, $id);
}
