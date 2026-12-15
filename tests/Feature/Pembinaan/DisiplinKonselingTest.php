<?php

use App\Actions\Bk\BatalkanCatatanPoin;
use App\Actions\Bk\BukaCatatanKonseling;
use App\Actions\Bk\CatatKonseling;
use App\Actions\Bk\CatatPelanggaran;
use App\Actions\Bk\CatatPrestasi;
use App\Agent\ResultStatus;
use App\Agent\Risk;
use App\Enums\StatusSuratPanggilan;
use App\Models\AuditLog;
use App\Models\KategoriPoin;
use App\Models\Konseling;
use App\Models\SuratPanggilan;
use App\Models\TindakanSantri;
use App\Support\Pembinaan\PoinDisiplin;
use Database\Seeders\PembinaanBawaanSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    hariUji();
    Storage::fake('local');
    app(PembinaanBawaanSeeder::class)->run();
});

function kategori(string $kode): int
{
    return (int) KategoriPoin::query()->withoutGlobalScopes(['unit'])->where('kode', $kode)->value('id');
}

it('poin melewati ambang 75 → surat panggilan wali bernomor + PDF terbit otomatis, sekali per tahun ajaran', function () {
    $unit = unit();
    $kelas = kelasUji($unit, nama: '1A', tingkat: 1);
    $santri = santriUji($unit, $kelas, ['nama' => 'Ahmad Fadil']);
    $wk = pengguna('wakil_kesiswaan', [$unit]);

    $r1 = jalankan(CatatPelanggaran::class, $wk, ['santri_id' => $santri->id, 'pelanggaran_kategori_id' => kategori('P-KLH')]);
    expect($r1->data['poin_bersih'])->toBe(50)
        ->and($r1->data['surat_panggilan_ids'])->toBe([])
        ->and(TindakanSantri::query()->pluck('tindakan')->map->value->all())->toBe(['teguran_lisan', 'teguran_tertulis']);

    $r2 = jalankan(CatatPelanggaran::class, $wk, ['santri_id' => $santri->id, 'pelanggaran_kategori_id' => kategori('P-KLR')]);
    expect($r2->data['poin_bersih'])->toBe(75)->and($r2->data['surat_panggilan_ids'])->toHaveCount(1);

    $surat = SuratPanggilan::query()->sole();
    expect($surat->status)->toBe(StatusSuratPanggilan::Terbit)
        ->and($surat->otomatis)->toBeTrue()
        ->and($surat->nomor)->not->toBeEmpty()
        ->and($surat->pdf_path)->not->toBeNull()
        ->and(Storage::disk('local')->exists((string) $surat->pdf_path))->toBeTrue()
        ->and(substr((string) Storage::disk('local')->get((string) $surat->pdf_path), 0, 4))->toBe('%PDF')
        ->and(collect($r2->warnings)->implode(' '))->toContain($surat->nomor);

    // Ambang yang sama tidak memicu surat kedua.
    jalankan(CatatPelanggaran::class, $wk, ['santri_id' => $santri->id, 'pelanggaran_kategori_id' => kategori('P-TLT')]);
    expect(SuratPanggilan::query()->count())->toBe(1);

    // Unduh PDF: BK boleh (dicatat di audit), santri tidak.
    masukSebagai(pengguna('wakil_kesiswaan', [$unit]));
    $resp = $this->get(route('filament.admin.pembinaan.surat-panggilan', ['surat' => $surat->id]));
    $resp->assertOk();
    expect($resp->headers->get('content-type'))->toContain('application/pdf')
        ->and(AuditLog::query()->where('action', 'dokumen.catat_unduh_pembinaan')->count())->toBe(1);

    masukSebagai(pengguna('santri', [$unit]));
    $this->get(route('filament.admin.pembinaan.surat-panggilan', ['surat' => $surat->id]))->assertForbidden();
});

it('prestasi mengurangi poin bersih; pembatalan pelanggaran tidak mencabut surat', function () {
    $unit = unit();
    $santri = santriUji($unit, kelasUji($unit));
    $p = jalankan(CatatPelanggaran::class, admin(), ['santri_id' => $santri->id, 'pelanggaran_kategori_id' => kategori('P-CRI')]);
    $ta = PoinDisiplin::tahunAjaranAktif($unit->id);

    expect(SuratPanggilan::query()->count())->toBe(1);

    jalankan(CatatPrestasi::class, admin(), [
        'santri_id' => $santri->id, 'judul' => 'Juara MHQ', 'bidang' => 'tahfidz', 'tingkat' => 'provinsi',
        'tanggal' => '2026-12-10', 'pelanggaran_kategori_id' => kategori('R-PRV'),
    ]);
    expect(PoinDisiplin::santri($santri->id, (int) $ta)['bersih'])->toBe(45);

    jalankan(BatalkanCatatanPoin::class, admin(), ['jenis' => 'pelanggaran', 'id' => $p->data['id'], 'alasan' => 'Salah santri']);
    expect(PoinDisiplin::santri($santri->id, (int) $ta)['bersih'])->toBe(0)
        ->and(SuratPanggilan::query()->sole()->status)->toBe(StatusSuratPanggilan::Terbit);
});

it('konseling: catatan terenkripsi, hanya konselor/mudir yang membuka, audit tanpa isi, agent ditolak', function () {
    $unit = unit();
    $santri = santriUji($unit, kelasUji($unit));
    $konselor = pengguna('konselor', [$unit]);
    $rahasia = 'Santri bercerita tentang masalah keluarga yang sangat pribadi.';

    $hasil = jalankan(CatatKonseling::class, $konselor, [
        'jenis' => 'individu', 'santri_ids' => [$santri->id], 'waktu' => '2026-12-14 07:30:00',
        'topik' => 'Adaptasi', 'catatan_rahasia' => $rahasia,
    ]);
    $id = (int) $hasil->data['id'];

    $mentah = (string) DB::table('konseling')->where('id', $id)->value('catatan');
    expect($mentah)->not->toContain('masalah keluarga')
        ->and(Konseling::query()->withoutGlobalScopes(['unit'])->findOrFail($id)->catatan)->toBe($rahasia);

    $buka = jalankan(BukaCatatanKonseling::class, $konselor, ['id' => $id]);
    expect($buka->data['catatan'])->toBe($rahasia);

    $jejak = AuditLog::query()->whereIn('action', ['bk.catat_konseling', 'bk.buka_catatan_konseling'])->get();
    expect($jejak)->toHaveCount(2)
        ->and(json_encode($jejak->map->only(['before', 'after'])->all()))->not->toContain('masalah keluarga');

    expect(fn () => jalankan(BukaCatatanKonseling::class, pengguna('wakil_kesiswaan', [$unit]), ['id' => $id]))
        ->toThrow(AuthorizationException::class);

    expect(fn () => jalankan(BukaCatatanKonseling::class, agentActor(Risk::R3), ['id' => $id]))
        ->toThrow(AuthorizationException::class);
    expect((new BukaCatatanKonseling)->risk())->toBe(Risk::R3);

    expect(fn () => jalankan(BukaCatatanKonseling::class, pengguna('wali_kelas', [$unit]), ['id' => $id]))
        ->toThrow(AuthorizationException::class);

    // Kelas status tidak bocor lewat hasil.
    expect($hasil->status)->toBe(ResultStatus::Ok);
});
