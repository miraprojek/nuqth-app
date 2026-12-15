<?php

use App\Actions\Absensi\AbsenWajahMandiri;
use App\Actions\Absensi\AjukanIzinSantri;
use App\Actions\Absensi\BuatPerangkat;
use App\Actions\Absensi\CatatGerbangIzin;
use App\Actions\Absensi\CatatKedatanganSantri;
use App\Actions\Absensi\CatatPersetujuanData;
use App\Actions\Absensi\DaftarkanKartuRfid;
use App\Actions\Absensi\DaftarkanWajah;
use App\Actions\Absensi\HapusFotoBuktiKedaluwarsa;
use App\Actions\Absensi\HapusWajah;
use App\Actions\Absensi\PutuskanAbsenLokasi;
use App\Actions\Absensi\PutuskanIzinSantri;
use App\Actions\Akademik\BuatAgendaKalender;
use App\Actions\Sistem\UbahPengaturan;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\ResultStatus;
use App\Agent\Risk;
use App\Models\AbsensiPegawai;
use App\Models\AbsensiWajah;
use App\Models\AuditLog;
use App\Models\FaceEmbedding;
use App\Models\IzinSantri;
use App\Models\KartuRfid;
use App\Models\KedatanganSantri;
use App\Models\Pegawai;
use App\Models\PerangkatAbsen;
use App\Models\PersetujuanData;
use App\Models\Unit;
use App\Support\Geo;
use App\Support\Wajah\FotoBukti;
use Database\Seeders\DemoWajahLokasiSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    hariUji();
    Storage::fake(FotoBukti::DISK);
});

/** Lokasi ±5 km dari pondok. */
const LAT_LUAR = -7.9100;
const LNG_LUAR = 111.4900;

/** @return array{pegawai: Pegawai, vektor: list<float>, unit: Unit} */
function pegawaiBerwajah(?Unit $unit = null, int $benih = 11): array
{
    $unit ??= unit('SMP', 'smp');
    $pegawai = ustadzUji($unit, "Ustadz {$benih}");

    return ['pegawai' => $pegawai, 'vektor' => daftarkanWajahUji($pegawai, $benih), 'unit' => $unit];
}

/** @param array<string, mixed> $tambahan */
function absenMandiri(Pegawai $pegawai, array $vektor, float $lat = LAT_PONDOK, float $lng = LNG_PONDOK, array $tambahan = []): ActionResult
{
    return jalankan(AbsenWajahMandiri::class, $pegawai->user, [
        'embedding' => geserVektor($vektor, 0.02, 99), 'lat' => $lat, 'lng' => $lng, 'akurasi' => 12, ...$tambahan,
    ]);
}

// ---------------------------------------------------------------- Geofence

it('mencek geofence banyak titik dan null bila belum diatur', function () {
    expect(Geo::cek(LAT_PONDOK, LNG_PONDOK))->toBeNull();

    jalankan(UbahPengaturan::class, Actor::system(), ['values' => ['absensi' => ['geofence' => [
        ['nama' => 'Putra', 'lat' => LAT_PONDOK, 'lng' => LNG_PONDOK, 'radius_m' => 200],
        ['nama' => 'Putri', 'lat' => -7.8600, 'lng' => 111.4700, 'radius_m' => 150],
    ]]]]);

    expect(Geo::cek(LAT_PONDOK + 0.001, LNG_PONDOK))->toMatchArray(['di_dalam' => true, 'nama' => 'Putra'])
        ->and(Geo::cek(-7.8601, 111.4701))->toMatchArray(['di_dalam' => true, 'nama' => 'Putri'])
        ->and(Geo::cek(LAT_LUAR, LNG_LUAR))->toMatchArray(['di_dalam' => false, 'nama' => 'Putra']);
});

it('memvalidasi pengaturan geofence', function () {
    expect(fn () => jalankan(UbahPengaturan::class, Actor::system(), ['values' => ['absensi' => ['geofence' => [
        ['nama' => 'Terlalu kecil', 'lat' => LAT_PONDOK, 'lng' => LNG_PONDOK, 'radius_m' => 5],
    ]]]]))->toThrow(ValidationException::class);

    expect(fn () => jalankan(UbahPengaturan::class, Actor::system(), ['values' => ['absensi' => ['wajah_ambang' => 0.95]]]))
        ->toThrow(ValidationException::class);
});

// ---------------------------------------------------------------- Persetujuan & data wajah

it('menolak pendaftaran wajah santri tanpa persetujuan wali', function () {
    $santri = santriUji(unit());

    expect(fn () => daftarkanWajahUji($santri, 1))->toThrow(ValidationException::class);
    expect(FaceEmbedding::query()->count())->toBe(0);

    izinkanData($santri, 'gps');
    expect(fn () => daftarkanWajahUji($santri, 1))->toThrow(ValidationException::class);

    izinkanData($santri, 'wajah');
    daftarkanWajahUji($santri, 1);
    expect(FaceEmbedding::query()->where('person_id', $santri->id)->count())->toBe(3);
});

it('menyimpan embedding terenkripsi dan tidak pernah membocorkannya ke hasil, serialisasi, atau audit', function () {
    $santri = santriUji(unit());
    izinkanData($santri, 'wajah');
    $v = vektorWajah(5);

    $hasil = jalankan(DaftarkanWajah::class, admin(), ['person_type' => 'santri', 'person_id' => $santri->id, 'sampel' => [$v, geserVektor($v)]]);
    $mentah = (string) DB::table('face_embeddings')->value('vector');
    $model = FaceEmbedding::query()->firstOrFail();

    expect($mentah)->not->toContain((string) $v[0])
        ->and(json_decode((string) base64_decode($mentah), true))->toHaveKeys(['iv', 'value', 'mac'])
        ->and($model->vector)->toBe($v)
        ->and($model->toArray())->not->toHaveKey('vector')
        ->and(json_encode($hasil->toArray()))->not->toContain((string) $v[0]);

    $audit = AuditLog::query()->where('action', app(DaftarkanWajah::class)->key())->sole();
    expect(json_encode([$audit->before, $audit->after, $audit->meta]))->not->toContain((string) $v[0])
        ->and(json_encode($audit->after))->toContain('jumlah_sampel_wajah');
});

it('menolak sampel wajah yang tidak konsisten (orang berbeda) dan vektor rusak', function () {
    $pegawai = ustadzUji(unit());

    expect(fn () => jalankan(DaftarkanWajah::class, Actor::system(), ['person_type' => 'pegawai', 'person_id' => $pegawai->id, 'sampel' => [vektorWajah(1), vektorWajah(2)], 'persetujuan_diri' => true]))
        ->toThrow(ValidationException::class);
    expect(fn () => jalankan(DaftarkanWajah::class, Actor::system(), ['person_type' => 'pegawai', 'person_id' => $pegawai->id, 'sampel' => [array_fill(0, 127, 0.1)], 'persetujuan_diri' => true]))
        ->toThrow(ValidationException::class);
    expect(fn () => jalankan(DaftarkanWajah::class, Actor::system(), ['person_type' => 'pegawai', 'person_id' => $pegawai->id, 'sampel' => [vektorWajah(1)]]))
        ->toThrow(ValidationException::class, 'setuju');
});

it('mencabut persetujuan wajah menghapus embedding secara permanen tetapi riwayat persetujuan tetap', function () {
    $santri = santriUji(unit());
    izinkanData($santri, 'wajah');
    daftarkanWajahUji($santri, 3);

    $hasil = jalankan(CatatPersetujuanData::class, admin(), ['santri_id' => $santri->id, 'jenis' => 'wajah', 'status' => 'dicabut', 'cara' => 'lisan_tercatat']);

    expect(DB::table('face_embeddings')->count())->toBe(0)
        ->and(PersetujuanData::query()->where('santri_id', $santri->id)->count())->toBe(2)
        ->and($hasil->data['embedding_dihapus'])->toBe(3)
        ->and($hasil->message)->toContain('dihapus permanen');

    // status yang sama → tanpa perubahan & tanpa audit baru
    $audit = AuditLog::query()->count();
    jalankan(CatatPersetujuanData::class, admin(), ['santri_id' => $santri->id, 'jenis' => 'wajah', 'status' => 'dicabut', 'cara' => 'lisan_tercatat']);
    expect(AuditLog::query()->count())->toBe($audit);
});

it('menghapus wajah pegawai secara permanen dengan audit tanpa vektor', function () {
    ['pegawai' => $p] = pegawaiBerwajah();

    jalankan(HapusWajah::class, admin(), ['person_type' => 'pegawai', 'person_id' => $p->id, 'alasan' => 'Ganti foto']);

    expect(DB::table('face_embeddings')->count())->toBe(0)
        ->and(AuditLog::query()->where('action', app(HapusWajah::class)->key())->sole()->after)->toMatchArray(['jumlah_sampel_wajah' => 0]);
});

it('tidak menyimpan koordinat santri di gerbang izin tanpa persetujuan GPS', function () {
    $k = kelasAbsen(1);
    $santri = $k['santri'][0];
    $id = (int) jalankan(AjukanIzinSantri::class, Actor::system(), ['santri_id' => $santri->id, 'jenis' => 'keluar', 'keperluan' => 'Berobat', 'mulai' => '2026-12-14 09:00', 'rencana_kembali' => '2026-12-14 11:00'])->data['id'];
    jalankan(PutuskanIzinSantri::class, Actor::system(), ['izin_id' => $id, 'keputusan' => 'setujui']);

    $hasil = jalankan(CatatGerbangIzin::class, Actor::system(), ['izin_id' => $id, 'aksi' => 'keluar', 'lat' => -7.87, 'lng' => 111.46]);

    expect(IzinSantri::query()->withoutGlobalScopes()->findOrFail($id)->lat_keluar)->toBeNull()
        ->and(implode(' ', $hasil->warnings))->toContain('GPS');
});

// ---------------------------------------------------------------- Absen wajah mandiri pegawai

it('absen masuk lalu pulang di dalam geofence langsung tercatat dengan metode wajah', function () {
    aturGeofence();
    ['pegawai' => $p, 'vektor' => $v] = pegawaiBerwajah();

    $masuk = absenMandiri($p, $v);
    expect($masuk->data)->toMatchArray(['tujuan' => 'masuk', 'status' => 'otomatis', 'di_geofence' => true]);

    hariUji('2026-12-14 15:30:00');
    absenMandiri($p, $v);

    $baris = AbsensiPegawai::query()->withoutGlobalScopes()->where('pegawai_id', $p->id)->sole();
    expect($baris->status->value)->toBe('hadir')
        ->and($baris->metode->value)->toBe('wajah')
        ->and(substr((string) $baris->jam_masuk, 0, 5))->toBe('08:00')
        ->and(substr((string) $baris->jam_pulang, 0, 5))->toBe('15:30')
        ->and(AbsensiWajah::query()->where('person_id', $p->id)->count())->toBe(2)
        ->and(AbsensiWajah::query()->whereNotNull('absensi_pegawai_id')->count())->toBe(2);
});

it('menolak wajah orang lain, wajah belum terdaftar, dan geofence belum diatur', function () {
    ['pegawai' => $p, 'vektor' => $v] = pegawaiBerwajah();
    $tanpaWajah = ustadzUji(unit('MA', 'ma'), 'Belum Daftar');

    expect(fn () => absenMandiri($p, $v))->toThrow(ValidationException::class, 'geofence');

    aturGeofence();
    expect(fn () => absenMandiri($p, vektorWajah(999)))->toThrow(ValidationException::class, 'tidak cocok')
        ->and(fn () => absenMandiri($tanpaWajah, $v))->toThrow(ValidationException::class, 'belum didaftarkan')
        ->and(fn () => jalankan(AbsenWajahMandiri::class, admin(), ['embedding' => $v, 'lat' => LAT_PONDOK, 'lng' => LNG_PONDOK]))->toThrow(AuthorizationException::class);
    expect(AbsensiWajah::query()->count())->toBe(0);
});

it('di luar geofence wajib foto + keterangan lalu masuk antrean, disetujui menjadi Dinas Luar', function () {
    aturGeofence();
    ['pegawai' => $p, 'vektor' => $v, 'unit' => $unit] = pegawaiBerwajah();

    try {
        absenMandiri($p, $v, LAT_LUAR, LNG_LUAR);
        $this->fail('Seharusnya meminta bukti.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKeys(['foto', 'keterangan']);
    }

    expect(fn () => absenMandiri($p, $v, LAT_LUAR, LNG_LUAR, ['foto' => 'data:image/jpeg;base64,'.base64_encode('bukan gambar'), 'keterangan' => 'Tugas']))
        ->toThrow(ValidationException::class);

    $hasil = absenMandiri($p, $v, LAT_LUAR, LNG_LUAR, ['foto' => DemoWajahLokasiSeeder::FOTO, 'keterangan' => 'Rapat di Kemenag']);
    $absen = AbsensiWajah::query()->findOrFail($hasil->data['id']);

    expect($absen->status_persetujuan->value)->toBe('menunggu')
        ->and($absen->di_geofence)->toBeFalse()
        ->and($absen->jarak_m)->toBeGreaterThan(4000)
        ->and(Storage::disk(FotoBukti::DISK)->exists((string) $absen->foto_bukti))->toBeTrue()
        ->and(AbsensiPegawai::query()->withoutGlobalScopes()->count())->toBe(0);

    // tidak boleh dobel saat masih menunggu
    expect(fn () => absenMandiri($p, $v, LAT_LUAR, LNG_LUAR, ['foto' => DemoWajahLokasiSeeder::FOTO, 'keterangan' => 'Lagi']))
        ->toThrow(ValidationException::class, 'menunggu persetujuan');

    // pemohon tidak boleh memutuskan sendiri; tanpa izin putuskan ditolak
    expect(fn () => jalankan(PutuskanAbsenLokasi::class, $p->user, ['absensi_wajah_id' => $absen->id, 'keputusan' => 'setujui']))
        ->toThrow(AuthorizationException::class);

    $mudir = pengguna('mudir', [$unit]);
    jalankan(PutuskanAbsenLokasi::class, $mudir, ['absensi_wajah_id' => $absen->id, 'keputusan' => 'setujui']);

    $baris = AbsensiPegawai::query()->withoutGlobalScopes()->where('pegawai_id', $p->id)->sole();
    expect($baris->status->value)->toBe('dinas_luar')
        ->and($baris->metode->value)->toBe('wajah')
        ->and($absen->fresh()?->status_persetujuan->value)->toBe('disetujui')
        ->and($absen->fresh()?->diputuskan_oleh)->toBe($mudir->id);

    expect(fn () => jalankan(PutuskanAbsenLokasi::class, $mudir, ['absensi_wajah_id' => $absen->id, 'keputusan' => 'tolak', 'alasan' => 'x']))
        ->toThrow(ValidationException::class);
});

it('menolak absen lokasi wajib beralasan dan tidak membuat catatan kehadiran', function () {
    aturGeofence();
    ['pegawai' => $p, 'vektor' => $v, 'unit' => $unit] = pegawaiBerwajah();
    $id = absenMandiri($p, $v, LAT_LUAR, LNG_LUAR, ['foto' => DemoWajahLokasiSeeder::FOTO, 'keterangan' => 'Di rumah'])->data['id'];
    $admin = pengguna('admin_unit', [$unit]);

    expect(fn () => jalankan(PutuskanAbsenLokasi::class, $admin, ['absensi_wajah_id' => $id, 'keputusan' => 'tolak']))->toThrow(ValidationException::class);

    jalankan(PutuskanAbsenLokasi::class, $admin, ['absensi_wajah_id' => $id, 'keputusan' => 'tolak', 'alasan' => 'Tanpa surat tugas']);

    expect(AbsensiWajah::query()->findOrFail($id)->alasan_tolak)->toBe('Tanpa surat tugas')
        ->and(AbsensiPegawai::query()->withoutGlobalScopes()->count())->toBe(0);

    // admin unit lain tidak melihat/memutuskan
    $lain = pengguna('admin_unit', [unit('MA', 'ma')]);
    $id2 = absenMandiri($p, $v, LAT_LUAR, LNG_LUAR, ['foto' => DemoWajahLokasiSeeder::FOTO, 'keterangan' => 'Ulang'])->data['id'];
    expect(fn () => jalankan(PutuskanAbsenLokasi::class, $lain, ['absensi_wajah_id' => $id2, 'keputusan' => 'setujui']))->toThrow(Throwable::class);
});

it('menandai curiga fake GPS walau di dalam geofence', function (array $lokasi, string $alasan) {
    aturGeofence();
    ['pegawai' => $p, 'vektor' => $v] = pegawaiBerwajah();

    expect(fn () => absenMandiri($p, $v, tambahan: $lokasi))->toThrow(ValidationException::class);

    $id = absenMandiri($p, $v, tambahan: [...$lokasi, 'foto' => DemoWajahLokasiSeeder::FOTO, 'keterangan' => 'GPS bermasalah'])->data['id'];
    $absen = AbsensiWajah::query()->findOrFail($id);

    expect($absen->di_geofence)->toBeTrue()
        ->and($absen->flag_fakegps)->toBeTrue()
        ->and($absen->status_persetujuan->value)->toBe('menunggu')
        ->and(implode(' ', $absen->alasan_fakegps ?? []))->toContain($alasan);
})->with([
    'mock location' => [['mocked' => true], 'tiruan'],
    'akurasi terlalu sempurna' => [['akurasi' => 0.4], '< 1 m'],
    'akurasi buruk' => [['akurasi' => 900], 'terlalu rendah'],
]);

it('menandai lompatan lokasi yang mustahil dan koordinat kembar hari lain', function () {
    aturGeofence(5000);
    ['pegawai' => $p, 'vektor' => $v] = pegawaiBerwajah();

    absenMandiri($p, $v, LAT_PONDOK + 0.03, LNG_PONDOK); // ±3,3 km, radius 5 km → masih di dalam
    hariUji('2026-12-14 08:01:00');
    $id = absenMandiri($p, $v, LAT_PONDOK - 0.02, LNG_PONDOK - 0.02, ['foto' => DemoWajahLokasiSeeder::FOTO, 'keterangan' => 'Pulang cepat'])->data['id'];
    expect(implode(' ', AbsensiWajah::query()->findOrFail($id)->alasan_fakegps ?? []))->toContain('Lompatan');

    hariUji('2026-12-15 08:00:00');
    $id = absenMandiri($p, $v, LAT_PONDOK + 0.03, LNG_PONDOK, ['foto' => DemoWajahLokasiSeeder::FOTO, 'keterangan' => 'Sama persis'])->data['id'];
    expect(implode(' ', AbsensiWajah::query()->findOrFail($id)->alasan_fakegps ?? []))->toContain('persis sama');
});

it('menghapus berkas foto bukti yang lewat masa simpan tanpa menghapus catatannya', function () {
    aturGeofence();
    ['pegawai' => $p, 'vektor' => $v] = pegawaiBerwajah();
    $id = absenMandiri($p, $v, LAT_LUAR, LNG_LUAR, ['foto' => DemoWajahLokasiSeeder::FOTO, 'keterangan' => 'Tugas'])->data['id'];
    $path = (string) AbsensiWajah::query()->findOrFail($id)->foto_bukti;

    // Yang masih menunggu tidak pernah dihapus.
    hariUji('2027-04-01 08:00:00');
    jalankan(HapusFotoBuktiKedaluwarsa::class, Actor::system());
    expect(Storage::disk(FotoBukti::DISK)->exists($path))->toBeTrue();

    jalankan(PutuskanAbsenLokasi::class, admin(), ['absensi_wajah_id' => $id, 'keputusan' => 'tolak', 'alasan' => 'Uji retensi']);

    jalankan(HapusFotoBuktiKedaluwarsa::class, Actor::system()); // > 90 hari

    expect(AbsensiWajah::query()->findOrFail($id)->foto_bukti)->toBeNull()
        ->and(Storage::disk(FotoBukti::DISK)->exists($path))->toBeFalse();
});

it('dry run absen mandiri tidak menyimpan baris maupun berkas foto', function () {
    aturGeofence();
    ['pegawai' => $p, 'vektor' => $v] = pegawaiBerwajah();

    $hasil = jalankan(AbsenWajahMandiri::class, $p->user, ['embedding' => $v, 'lat' => LAT_LUAR, 'lng' => LNG_LUAR, 'foto' => DemoWajahLokasiSeeder::FOTO, 'keterangan' => 'Uji'], dryRun: true);

    expect($hasil->dryRun)->toBeTrue()
        ->and(AbsensiWajah::query()->count())->toBe(0)
        ->and(Storage::disk(FotoBukti::DISK)->allFiles())->toBe([]);
});

// ---------------------------------------------------------------- Kedatangan

it('mencatat kedatangan setelah libur dengan penanda terlambat dan menolak dobel', function () {
    $santri = santriUji(unit());
    $libur = jalankan(BuatAgendaKalender::class, Actor::system(), ['judul' => 'Libur semester', 'jenis' => 'libur', 'tanggal_mulai' => '2026-12-05', 'tanggal_selesai' => '2026-12-13'])->data['id'];
    $lain = santriUji(unit('MA', 'ma'));

    $tepat = jalankan(CatatKedatanganSantri::class, Actor::system(), ['santri_id' => $santri->id, 'kalender_event_id' => $libur, 'waktu' => '2026-12-13 15:00:00']);
    $telat = jalankan(CatatKedatanganSantri::class, Actor::system(), ['santri_id' => $lain->id, 'waktu' => '2026-12-14 07:30:00']);

    expect($tepat->data['terlambat'])->toBeFalse()
        ->and($telat->data['terlambat'])->toBeTrue()
        ->and(KedatanganSantri::query()->withoutGlobalScopes()->count())->toBe(2);

    expect(fn () => jalankan(CatatKedatanganSantri::class, Actor::system(), ['santri_id' => $santri->id, 'kalender_event_id' => $libur]))
        ->toThrow(ValidationException::class, 'sudah tercatat');
});

// ---------------------------------------------------------------- Agent & risiko

it('memberlakukan risiko untuk AI agent: R3 ditolak, R2 tertahan, R1 jalan, dry run tidak menyimpan', function () {
    $santri = santriUji(unit());
    izinkanData($santri, 'wajah');

    $r3 = jalankan(BuatPerangkat::class, agentActor(Risk::R3), ['nama' => 'Kiosk', 'jenis' => 'kiosk', 'mode' => 'harian']);
    expect($r3->status)->toBe(ResultStatus::Rejected)
        ->and(PerangkatAbsen::query()->withoutGlobalScopes()->count())->toBe(0);

    $r2 = jalankan(DaftarkanKartuRfid::class, agentActor(Risk::R3), ['uid' => 'A1B2C3D4', 'pemilik_type' => 'santri', 'pemilik_id' => $santri->id]);
    expect($r2->status)->not->toBe(ResultStatus::Ok)
        ->and(KartuRfid::query()->count())->toBe(0);

    $kering = jalankan(DaftarkanWajah::class, agentActor(Risk::R3), ['person_type' => 'santri', 'person_id' => $santri->id, 'sampel' => [vektorWajah(4)]], dryRun: true);
    expect($kering->dryRun)->toBeTrue()
        ->and(FaceEmbedding::query()->count())->toBe(0);

    $libur = jalankan(BuatAgendaKalender::class, Actor::system(), ['judul' => 'Libur', 'jenis' => 'libur', 'tanggal_mulai' => '2026-12-05', 'tanggal_selesai' => '2026-12-13'])->data['id'];
    $r1 = jalankan(CatatKedatanganSantri::class, agentActor(Risk::R1), ['santri_id' => $santri->id, 'kalender_event_id' => $libur]);
    expect($r1->status)->toBe(ResultStatus::Ok);
});
