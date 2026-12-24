<?php

use App\Mcp\Servers\PondokServer;
use App\Models\AgentAksi;
use App\Models\AsramaGedung;
use App\Models\BankSoal;
use App\Models\Berita;
use App\Models\BuktiTransfer;
use App\Models\KategoriPoin;
use App\Models\KejadianAsrama;
use App\Models\KoperasiPo;
use App\Models\Pelanggaran;
use App\Models\PotensiInstrumen;
use App\Models\PotensiProfil;
use App\Models\PotensiSesi;
use App\Models\RaporCetak;
use App\Models\RewardPegawai;
use App\Models\Santri;
use App\Models\Soal;
use App\Models\SuratKeluar;
use App\Models\SuratPanggilan;
use App\Models\Vendor;
use Database\Seeders\PembinaanBawaanSeeder;
use Database\Seeders\PotensiMasterSeeder;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/** Tata kelola tool tulis Fase 13A: skop, dry_run, idempotensi, dan antrean R2. */
beforeEach(function () {
    Queue::fake();
    Storage::fake('local');
    hariUji('2026-12-14 08:00:00');
    aiPalsu();
});

/** @return array{0: string, 1: array<string, mixed>} model yang bertambah + argumen sah */
function siapTulis(string $tool): array
{
    $toko = in_array($tool, ['koperasi_po_draf', 'reward_ajukan'], true) ? tokoUji() : null;
    $unit = $toko['unit'] ?? unit();
    $kelas = kelasUji($unit);
    $santri = santriUji($unit, $kelas);

    return match ($tool) {
        'rapor_buat_draf_pdf' => [RaporCetak::class, ['kelas_id' => $kelas->id, 'semester' => 1]],
        'asrama_catat_kejadian' => [KejadianAsrama::class, ['asrama_gedung_id' => AsramaGedung::query()->create(['nama' => 'Gedung Uji', 'jk' => 'L', 'unit_id' => $unit->id])->id,
            'jenis' => 'kerusakan', 'tingkat' => 'ringan', 'judul' => 'Lampu mati', 'uraian' => 'Lampu lorong lantai dua mati.', 'santri_ids' => [$santri->id]]],
        'bk_catat_pelanggaran' => [Pelanggaran::class, (function () use ($santri): array {
            app(PembinaanBawaanSeeder::class)->run();

            return ['santri_id' => $santri->id, 'pelanggaran_kategori_id' => KategoriPoin::query()->where('kode', 'P-TLT')->value('id')];
        })()],
        'bk_draf_surat_panggilan' => [SuratPanggilan::class, ['santri_id' => $santri->id, 'perihal' => 'Pembinaan', 'alasan_panggilan' => 'Perlu dibahas bersama wali.']],
        'surat_draf_keluar' => [SuratKeluar::class, ['tujuan' => 'Wali santri', 'unit_id' => $unit->id, 'kode' => 'UND', 'perihal' => 'Undangan', 'isi' => 'Dengan hormat, kami mengundang.']],
        'cms_draf_berita' => [Berita::class, ['judul' => 'Kegiatan akhir semester', 'isi' => 'Kegiatan berjalan lancar.']],
        'santri_draf_tambah' => [Santri::class, ['unit_id' => $unit->id, 'nis' => 'N-9001', 'nama' => 'Santri Baru Uji', 'jk' => 'L']],
        'soal_buat_draf' => [Soal::class, ['bank_soal_id' => BankSoal::query()->create(['unit_id' => $unit->id, 'mapel_id' => mapelKelasUji($kelas)->mapel_id, 'nama' => 'Bank Uji'])->id,
            'jenis' => 'pg', 'pertanyaan' => 'Ibu kota Indonesia?', 'opsi' => ['Bandung', 'Jakarta'], 'kunci_json' => ['B']]],
        'potensi_draf_sesi' => [PotensiSesi::class, (function () use ($unit, $kelas): array {
            app(PotensiMasterSeeder::class)->run();

            return ['unit_id' => $unit->id, 'tahun_ajaran_id' => $kelas->tahun_ajaran_id, 'semester' => 1, 'instrumen_id' => PotensiInstrumen::query()->withoutGlobalScopes()->where('kode', 'KM')->value('id'), 'nama' => 'Sesi Agent', 'kelas_ids' => [$kelas->id]];
        })()],
        'potensi_draf_narasi' => [PotensiProfil::class, (function () use ($unit, $kelas, $santri): array {
            isiKmUji(sesiKmUji($unit, [$kelas]), $santri, ['R' => 10, 'L' => 3]);

            return ['santri_id' => $santri->id, 'tahun_ajaran_id' => $kelas->tahun_ajaran_id, 'semester' => 1];
        })()],
        'koperasi_po_draf' => [KoperasiPo::class, ['outlet_id' => $toko['toko'], 'vendor_id' => Vendor::query()->create(['kode' => 'V-UJI', 'nama' => 'Grosir Uji', 'is_aktif' => true])->id,
            'item' => [['produk_id' => $toko['roti'], 'qty' => 10, 'harga' => 3_100]]]],
        'reward_ajukan' => [RewardPegawai::class, ['unit_id' => $unit->id, 'sumber' => 'kinerja', 'dasar' => 'Pembimbing lomba', 'item' => [['pegawai_id' => ustadzUji($unit)->id, 'jumlah' => 100_000]]]],
        'surat_resmi_draf' => [SuratKeluar::class, ['jenis_surat' => 'keterangan', 'unit_id' => $unit->id, 'pegawai_id' => ustadzUji($unit)->id, 'rincian' => ['keperluan' => 'Administrasi bank']]],
        default => throw new InvalidArgumentException($tool),
    };
}

/** Tool → risiko hasil panggilan sah. */
dataset('tool tulis 13A', [
    'rapor_buat_draf_pdf' => ['rapor_buat_draf_pdf', 'ok'],
    'asrama_catat_kejadian' => ['asrama_catat_kejadian', 'ok'],
    'bk_catat_pelanggaran' => ['bk_catat_pelanggaran', 'ok'],
    'bk_draf_surat_panggilan' => ['bk_draf_surat_panggilan', 'ok'],
    'surat_draf_keluar' => ['surat_draf_keluar', 'ok'],
    'cms_draf_berita' => ['cms_draf_berita', 'ok'],
    'santri_draf_tambah' => ['santri_draf_tambah', 'pending_approval'],
    'soal_buat_draf' => ['soal_buat_draf', 'pending_approval'],
    'potensi_draf_sesi' => ['potensi_draf_sesi', 'ok'],
    'potensi_draf_narasi' => ['potensi_draf_narasi', 'ok'],
    'koperasi_po_draf' => ['koperasi_po_draf', 'ok'],
    'surat_resmi_draf' => ['surat_resmi_draf', 'ok'],
    'reward_ajukan' => ['reward_ajukan', 'pending_approval'],
]);

it('menjaga skop, dry_run, idempotensi, dan antrean persetujuan', function (string $tool, string $status) {
    [$model, $arg] = siapTulis($tool);
    $kelas = kelasTool($tool);
    $jumlah = fn (): int => $model::query()->withoutGlobalScopes()->count();
    $awal = $jumlah();
    $pj = admin();

    sebagaiAgent(tokenAgent($pj, ['dashboard:read'])[0]);
    PondokServer::tool($kelas, $arg)->assertNotRegistered();

    [$token] = tokenAgent($pj, [app($kelas)->scope()]);
    sebagaiAgent($token);

    $uji = hasilMcp(PondokServer::tool($kelas, $arg + ['dry_run' => true]));
    expect($uji['status'] ?? null)->toBe('ok', json_encode($uji))->and($uji['dry_run'])->toBeTrue()->and($jumlah())->toBe($awal)->and(AgentAksi::query()->count())->toBe(0);

    $kunci = $arg + ['idempotency_key' => "uji-{$tool}", 'alasan' => 'Uji tata kelola'];
    $satu = hasilMcp(PondokServer::tool($kelas, $kunci));
    expect($satu['status'] ?? null)->toBe($status, json_encode($satu));
    $sesudah = $jumlah();
    $antre = AgentAksi::query()->count();

    expect($sesudah)->toBe($status === 'ok' ? $awal + 1 : $awal)->and($antre)->toBe($status === 'ok' ? 0 : 1);

    hasilMcp(PondokServer::tool($kelas, $kunci));
    expect($jumlah())->toBe($sesudah)->and(AgentAksi::query()->count())->toBe($antre);
})->with('tool tulis 13A');

it('menaikkan pelanggaran yang melewati ambang disiplin menjadi R2 tanpa menerbitkan surat', function () {
    [, $arg] = siapTulis('bk_catat_pelanggaran');
    $arg['pelanggaran_kategori_id'] = KategoriPoin::query()->where('kode', 'P-KLH')->value('id');
    sebagaiAgent(tokenAgent(admin(), ['bk:write'])[0]);

    expect(panggilTool('bk_catat_pelanggaran', $arg + ['alasan' => 'Uji ambang'])['status'])->toBe('pending_approval')
        ->and(Pelanggaran::query()->count())->toBe(0)->and(SuratPanggilan::query()->count())->toBe(0)->and(AgentAksi::query()->count())->toBe(1);
});

it('mengajukan verifikasi hanya bila tepat satu bukti transfer cocok dengan mutasi', function () {
    $unit = unit();
    $kelas = kelasUji($unit);
    [$a, $b] = [santriUji($unit, $kelas), santriUji($unit, $kelas)];
    $bukti = fn ($s, int $jumlah, string $tgl) => BuktiTransfer::query()->create(['unit_id' => $unit->id, 'santri_id' => $s->id, 'tanggal_transfer' => $tgl, 'jumlah_transfer' => $jumlah, 'sumber' => 'petugas', 'status' => 'menunggu']);
    $bukti($a, 500_000, '2026-12-12');
    $bukti($a, 300_000, '2026-12-12');
    $bukti($b, 300_000, '2026-12-13');
    $bukti($b, 200_000, '2026-11-01');
    sebagaiAgent(tokenAgent(admin(), ['pembayaran:verify'])[0]);
    $cocok = fn (int $jumlah): array => panggilTool('bukti_transfer_usul_cocok', ['tanggal' => '2026-12-13', 'jumlah' => $jumlah, 'alasan' => 'Mutasi bank']);

    expect($cocok(300_000)['data'])->toMatchArray(['diajukan' => false])->and($cocok(300_000)['data']['calon'])->toHaveCount(2)
        ->and($cocok(200_000)['data']['calon'])->toBe([])->and(AgentAksi::query()->count())->toBe(0)
        ->and($cocok(500_000)['status'])->toBe('pending_approval')->and(AgentAksi::query()->count())->toBe(1)
        ->and(BuktiTransfer::query()->where('status', 'menunggu')->count())->toBe(4);
});
