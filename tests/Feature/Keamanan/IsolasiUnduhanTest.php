<?php

use App\Models\User;
use App\Support\AksesUnit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Permission;

/*
 * Setiap rute panel ber-ID wajib menolak staf unit lain walau semua izin dipegang (IDOR, ASVS V4.2.1).
 * Baris data dibuat mentah: yang diuji hanya gerbang akses, bukan isi dokumen. Karena itu kontrol positif
 * cukup memastikan staf unit pemilik tidak ditolak 403/404.
 */

/** Staf unit dengan SEMUA izin kecuali akses lintas unit, supaya penolakan hanya mungkin karena unit. */
function stafSerbaIzin(int $unitId): User
{
    $u = pengguna('admin_unit');
    $u->units()->sync([$unitId]);
    $u->givePermissionTo(Permission::query()->where('name', '!=', AksesUnit::IZIN_SEMUA)->get());

    return $u;
}

/** Isi satu baris apa adanya: kolom wajib diberi nilai pengisi, kunci asing tidak diperiksa. */
function barisMentah(string $tabel, array $isi = []): int
{
    foreach (Schema::getColumns($tabel) as $k) {
        if (array_key_exists($k['name'], $isi) || $k['nullable'] || $k['default'] !== null || $k['auto_increment']) {
            continue;
        }

        $isi[$k['name']] = match (true) {
            $k['type_name'] === 'enum' => str_getcsv(substr($k['type'], 5, -1), ',', "'", '')[0],
            in_array($k['type_name'], ['json', 'longtext'], true) => '[]',
            $k['type_name'] === 'date' => '2026-12-01',
            in_array($k['type_name'], ['datetime', 'timestamp'], true) => '2026-12-01 08:00:00',
            $k['type_name'] === 'time' => '08:00:00',
            str_contains($k['type_name'], 'char') || str_contains($k['type_name'], 'text') => substr(uniqid('u'), 0, preg_match('/\((\d+)\)/', $k['type'], $m) ? min(14, (int) $m[1]) : 14),
            default => 1,
        };
    }

    return (int) DB::table($tabel)->insertGetId($isi);
}

beforeEach(function () {
    seedPeran();
    Storage::fake('local');
    Storage::disk('local')->put('uji/berkas.pdf', '%PDF-1.4 uji');
    $this->unitA = unit('SMP', 'smp');
    $this->unitB = unit('SMA', 'sma');
    $this->kelas = kelasUji($this->unitA);
    $this->santri = santriUji($this->unitA, $this->kelas);
    DB::statement('SET FOREIGN_KEY_CHECKS=0');
});

afterEach(fn () => DB::statement('SET FOREIGN_KEY_CHECKS=1'));

/** @return array<string, Closure> nama rute => pembuat parameter; `$t` = konteks tes */
function ruteUnduhan(): array
{
    $event = fn ($t): int => barisMentah('ujian_event', ['unit_id' => $t->unitA->id]);
    $sesi = fn ($t): int => barisMentah('potensi_sesi', ['unit_id' => $t->unitA->id, 'kelas_ids' => json_encode([$t->kelas->id])]);
    $outlet = fn ($t): int => barisMentah('outlet', ['unit_id' => $t->unitA->id]);
    $ujian = fn ($t): int => barisMentah('ujian', ['unit_id' => $t->unitA->id, 'bank_soal_id' => barisMentah('bank_soal', ['unit_id' => $t->unitA->id])]);
    $jadwal = fn ($t): int => barisMentah('jadwal', ['kelas_id' => $t->kelas->id]);

    return [
        'cetak.buku-induk' => fn ($t) => ['santri' => $t->santri->id],
        'cetak.surat-mutasi' => fn ($t) => ['mutasi' => barisMentah('mutasi_santri', ['santri_id' => $t->santri->id])],
        'cetak.surat-izin' => fn ($t) => ['izin' => barisMentah('izin_santri', ['santri_id' => $t->santri->id, 'unit_id' => $t->unitA->id])],
        'absensi-lokasi.foto' => fn ($t) => ['absensiWajah' => barisMentah('absensi_wajah', ['unit_id' => $t->unitA->id, 'foto_bukti' => 'uji/berkas.pdf'])],
        'akademik.rapor-cetak' => fn ($t) => ['raporCetak' => barisMentah('rapor_cetak', ['kelas_id' => $t->kelas->id, 'status' => 'selesai', 'path' => 'uji/berkas.pdf'])],
        'akademik.rapor' => fn ($t) => ['kelas' => $t->kelas->id, 'semester' => 1],
        'akademik.rapor-dokumen' => fn ($t) => ['kelas' => $t->kelas->id, 'semester' => 1],
        'akademik.profil' => fn ($t) => ['kelas' => $t->kelas->id, 'semester' => 1],
        'akademik.legger' => fn ($t) => ['kelas' => $t->kelas->id, 'semester' => 1, 'format' => 'pdf'],
        'akademik.transkrip' => fn ($t) => ['transkrip' => barisMentah('transkrip', ['unit_id' => $t->unitA->id, 'santri_id' => $t->santri->id])],
        'akademik.skl' => fn ($t) => ['skl' => barisMentah('skl', ['unit_id' => $t->unitA->id, 'santri_id' => $t->santri->id])],
        'ijazah.cetak' => fn ($t) => ['ijazah' => barisMentah('ijazah', ['unit_id' => $t->unitA->id, 'santri_id' => $t->santri->id, 'jenis' => 'pondok'])],
        'ijazah.contoh' => fn ($t) => ['unit' => $t->unitA->id],
        'akademik.kartu-event' => fn ($t) => ['ujianEvent' => $event($t)],
        'ujian.ics' => fn ($t) => ['ujianEvent' => $event($t)],
        'potensi.data' => fn ($t) => ['santri' => $t->santri->id],
        'pembinaan.surat-panggilan' => fn ($t) => ['surat' => barisMentah('surat_panggilan', ['unit_id' => $t->unitA->id, 'santri_id' => $t->santri->id, 'pdf_path' => 'uji/berkas.pdf'])],
        'pembinaan.raport-tahfidz' => fn ($t) => ['santri' => $t->santri->id],
        'keuangan.kwitansi' => fn ($t) => ['pembayaran' => barisMentah('pembayaran', ['unit_id' => $t->unitA->id, 'santri_id' => $t->santri->id])],
        'keuangan.slip-gaji' => fn ($t) => ['slip' => barisMentah('gaji_slip', ['pegawai_id' => ustadzUji($t->unitA)->id])],
        'keuangan.bukti-transfer' => fn ($t) => ['bukti' => barisMentah('bukti_transfer', ['unit_id' => $t->unitA->id, 'santri_id' => $t->santri->id, 'berkas_path' => 'uji/berkas.pdf'])],
        'layanan.surat-keluar' => fn ($t) => ['surat' => barisMentah('surat_keluar', ['unit_id' => $t->unitA->id, 'jenis_surat' => 'umum'])],
        'layanan.kartu-pemilih' => fn ($t) => ['evoting' => barisMentah('evoting', ['unit_id' => $t->unitA->id, 'status' => 'dibuka'])],
        'layanan.foto-kerusakan' => fn ($t) => ['laporan' => barisMentah('laporan_kerusakan', ['ruang_id' => barisMentah('ruang', ['unit_id' => $t->unitA->id]), 'foto' => 'uji/berkas.pdf'])],
        'akademik.jurnal-foto' => fn ($t) => ['jurnal' => barisMentah('jurnal_mengajar', ['kelas_id' => $t->kelas->id, 'jadwal_id' => $jadwal($t), 'foto' => 'uji/berkas.pdf'])],
        'akademik.kartu-ujian' => fn ($t) => ['ujian' => tap($ujian($t), fn (int $id) => barisMentah('ujian_peserta', ['ujian_id' => $id, 'santri_id' => $t->santri->id, 'kelas_id' => $t->kelas->id]))],
        'akademik.rekap-cbt' => fn ($t) => ['ujian' => $ujian($t), 'format' => 'pdf'],
        'akademik.leger-cbt' => fn ($t) => ['ujian' => $ujian($t), 'kelas' => $t->kelas->id, 'format' => 'pdf'],
        'akademik.rencana-ajar' => fn ($t) => ['rencanaAjar' => barisMentah('rencana_ajar', ['kelas_id' => $t->kelas->id, 'status' => 'disetujui'])],
        'ijazah.pratinjau' => fn ($t) => ['pengajuan' => barisMentah('ijazah_pengajuan', ['unit_id' => $t->unitA->id, 'santri_id' => $t->santri->id])],
        'ijazah.berkas' => fn ($t) => ['berkas' => barisMentah('alumni_berkas', ['santri_id' => $t->santri->id, 'path' => 'uji/berkas.pdf', 'mime' => 'application/pdf'])],
        'ujian.cetak' => fn ($t) => ['ujianEvent' => $event($t), 'jenis' => 'jadwal-tulis', 'format' => 'pdf'],
        'ujian.ttd' => fn ($t) => ['ruangSesi' => barisMentah('ujian_ruang_sesi', ['ujian_event_id' => $event($t), 'ttd_path' => 'uji/berkas.pdf'])],
        'ujian.naskah' => fn ($t) => ['naskah' => barisMentah('ujian_naskah', ['ujian_tulis_jadwal_id' => barisMentah('ujian_tulis_jadwal', ['ujian_event_id' => $event($t)]), 'berkas' => '[{"path":"uji/berkas.pdf"}]']), 'versi' => 1],
        'kepribadian.laporan' => fn ($t) => ['laporan' => barisMentah('laporan_kepribadian', ['unit_id' => $t->unitA->id, 'santri_id' => $t->santri->id, 'kelas_id' => $t->kelas->id, 'status' => 'terbit'])],
        'potensi.kelas' => fn ($t) => ['sesi' => $sesi($t), 'kelas' => $t->kelas->id, 'jenis' => 'rekap'],
        'potensi.massal' => fn ($t) => ['cetak' => barisMentah('potensi_cetak', ['unit_id' => $t->unitA->id, 'sesi_id' => $sesi($t), 'kelas_id' => $t->kelas->id, 'status' => 'selesai', 'path' => 'uji/berkas.pdf'])],
        'potensi.grouping' => fn ($t) => ['grouping' => barisMentah('potensi_grouping', ['unit_id' => $t->unitA->id, 'sesi_id' => $sesi($t), 'kelas_id' => $t->kelas->id]), 'format' => 'csv'],
        'pembinaan.audio-setoran' => fn ($t) => ['setoran' => tap(barisMentah('setoran_hafalan', ['santri_id' => $t->santri->id, 'unit_id' => $t->unitA->id]), fn (int $id) => barisMentah('setoran_audio', ['setoran_hafalan_id' => $id, 'unit_id' => $t->unitA->id, 'path' => 'uji/berkas.pdf', 'mime' => 'audio/webm']))],
        'koperasi.struk' => fn ($t) => ['penjualan' => barisMentah('penjualan', ['outlet_id' => $outlet($t)])],
        'koperasi.dokumen' => fn ($t) => ['jenis' => 'po', 'id' => barisMentah('koperasi_po', ['unit_id' => $t->unitA->id, 'outlet_id' => $outlet($t), 'status' => 'disetujui', 'data' => '{}'])],
        'surat.resmi' => fn ($t) => ['surat' => barisMentah('surat_keluar', ['unit_id' => $t->unitA->id, 'jenis_surat' => 'spa'])],
        'surat.masuk' => fn ($t) => ['surat' => barisMentah('surat_masuk', ['unit_id' => $t->unitA->id, 'sifat' => 'biasa', 'berkas' => 'uji/berkas.pdf'])],
        'surat.cetak' => fn ($t) => ['cetak' => barisMentah('surat_cetak', ['unit_id' => $t->unitA->id, 'surat_ids' => json_encode([barisMentah('surat_keluar', ['unit_id' => $t->unitA->id, 'jenis_surat' => 'spa', 'status' => 'disahkan'])]), 'status' => 'selesai', 'path' => 'uji/berkas.pdf'])],
    ];
}

/** Rute ber-ID yang isolasi unitnya sudah dibuktikan di berkas tes domainnya, atau sengaja tidak terikat unit. */
const RUTE_DIUJI_DI_TEMPAT_LAIN = [
    'kepribadian.massal' => 'Kepribadian/LaporanKepribadianTest',
    'potensi.individu' => 'Potensi/DokumenPotensiTest',
    'potensi.profil' => 'Potensi/ProfilTerpaduTest',
    'potensi.iq' => 'Potensi/IqEksternalTest',
    'organisasi.pengurus' => 'Organisasi12g/HalamanTest',
    'organisasi.sop' => 'Organisasi12g/SopTest',
];

const RUTE_LINTAS_UNIT_SENGAJA = [
    'koperasi.foto-santri' => 'Kasir melayani santri semua unit; tautan bertanda tangan terbit hanya saat kartu dipindai.',
    'keuangan.kwitansi-donasi' => 'Donasi milik yayasan, tidak punya unit.',
    'layanan.buku-digital' => 'Koleksi perpustakaan dipakai bersama, bukan data pribadi.',
];

function bukaUnduhan(User $u, string $rute, array $param): TestResponse
{
    $nama = "filament.admin.{$rute}";
    $bertanda = in_array('signed', Route::getRoutes()->getByName($nama)->middleware(), true);
    app('auth')->forgetGuards();

    return test()->actingAs($u)->get($bertanda ? URL::temporarySignedRoute($nama, now()->addMinutes(5), $param) : route($nama, $param));
}

it('menolak staf unit lain dan menerima staf unit pemilik', function (string $rute) {
    $param = ruteUnduhan()[$rute]($this);

    expect(bukaUnduhan(stafSerbaIzin($this->unitB->id), $rute, $param)->getStatusCode())->toBeIn([403, 404])
        ->and(bukaUnduhan(stafSerbaIzin($this->unitA->id), $rute, $param)->getStatusCode())->not->toBeIn([302, 403, 404]);
})->with(array_keys(ruteUnduhan()));

it('mencakup semua rute panel ber-ID', function () {
    $ada = collect(Route::getRoutes())
        ->filter(fn ($r) => str_starts_with((string) $r->getActionName(), 'App\Http\Controllers') && str_starts_with((string) $r->getName(), 'filament.admin.')
            && array_diff($r->parameterNames(), ['format', 'jenis', 'arah']) !== [])
        ->map(fn ($r) => str_replace('filament.admin.', '', $r->getName()))->values()->all();

    expect($ada)->toEqualCanonicalizing([...array_keys(ruteUnduhan()), ...array_keys(RUTE_DIUJI_DI_TEMPAT_LAIN), ...array_keys(RUTE_LINTAS_UNIT_SENGAJA)]);
    foreach (RUTE_DIUJI_DI_TEMPAT_LAIN as $berkas) {
        expect(base_path("tests/Feature/{$berkas}.php"))->toBeFile();
    }
});

it('menolak dokumen SPMB dari unit lain walau tautannya sah', function () {
    $pendaftar = barisMentah('spmb_pendaftar', ['unit_id' => $this->unitA->id]);
    $dokumen = barisMentah('spmb_dokumen', ['spmb_pendaftar_id' => $pendaftar, 'path' => 'uji/berkas.pdf', 'mime' => 'application/pdf']);
    $url = URL::temporarySignedRoute('spmb.berkas', now()->addMinutes(5), ['dokumen' => $dokumen]);

    $this->actingAs(stafSerbaIzin($this->unitB->id))->get($url)->assertForbidden();
    app('auth')->forgetGuards();
    $this->actingAs(stafSerbaIzin($this->unitA->id))->get($url)->assertOk();
});
