<?php

use App\Actions\Santri\Bsan\BukaSurveiRasaAman;
use App\Actions\Santri\Bsan\TindakLanjutLaporanPerundungan;
use App\Actions\Santri\Bsan\TutupSurveiRasaAman;
use App\Models\AuditLog;
use App\Models\KasusBk;
use App\Models\LaporanPerundungan;
use App\Models\SurveiAmanJawaban;
use App\Support\Pembinaan\SurveiRasaAman;
use Database\Seeders\PembinaanBawaanSeeder;

beforeEach(fn () => hariUji());

it('lapor aman publik: anonim tanpa identitas/IP, kode lacak, tanggapan dapat dicek', function () {
    $unit = unit();
    $santri = santriUji($unit, kelasUji($unit));

    $this->get('/lapor-aman')->assertOk()->assertSee('Lapor Aman')->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    $this->post('/lapor-aman', [
        'unit_id' => $unit->id, 'mode' => 'anonim', 'pelapor_nama' => 'Nama Yang Harus Dibuang', 'jenis' => 'verbal',
        'korban' => 'Teman saya', 'isi_laporan' => 'Teman saya sering diejek setiap malam di kamar.',
    ])->assertRedirect('/lapor-aman')->assertSessionHas('kode_lacak');

    $laporan = LaporanPerundungan::query()->withoutGlobalScopes(['unit'])->sole();
    $audit = AuditLog::query()->where('action', 'santri.bsan.kirim_laporan_perundungan')->sole();

    expect($laporan->pelapor_nama)->toBeNull()
        ->and($laporan->kode_lacak)->toMatch('/^AMN-[A-Z0-9]{8}$/')
        ->and($audit->ip)->toBeNull()
        ->and($audit->user_id)->toBeNull()
        ->and(json_encode($audit->after))->not->toContain('diejek');

    jalankan(TindakLanjutLaporanPerundungan::class, admin(), [
        'id' => $laporan->id, 'status' => 'ditindaklanjuti', 'tanggapan_laporan' => 'Sudah ditangani musyrif.', 'buka_kasus_santri_id' => $santri->id,
    ]);

    expect(KasusBk::query()->withoutGlobalScopes(['unit'])->where('santri_id', $santri->id)->count())->toBe(1);

    $this->get('/lapor-aman/cek?kode='.$laporan->kode_lacak)->assertOk()->assertSee('Sudah ditangani musyrif.');
    $this->get('/lapor-aman/cek?kode=AMN-SALAH000')->assertOk()->assertSee('tidak ditemukan');
});

it('survei rasa aman: diisi anonim selama dibuka, ditolak setelah ditutup', function () {
    $unit = unit();
    $kelas = kelasUji($unit);
    $buka = jalankan(BukaSurveiRasaAman::class, admin(), ['unit_id' => $unit->id, 'judul' => 'Survei Desember', 'mulai' => '2026-12-14', 'selesai' => '2026-12-31']);
    $kode = $buka->data['kode'];
    $jawaban = array_fill_keys(array_keys(SurveiRasaAman::BUTIR), 4);

    $this->get("/survei-aman/{$kode}")->assertOk()->assertSee('Survei Desember');
    $this->post("/survei-aman/{$kode}", ['kelas_id' => $kelas->id, 'jk' => 'L', 'jawaban' => [...$jawaban, 'fisik' => 1]])
        ->assertRedirect("/survei-aman/{$kode}")->assertSessionHas('terkirim');

    $isi = SurveiAmanJawaban::query()->sole();
    expect($isi->merasa_tidak_aman)->toBeTrue()
        ->and(AuditLog::query()->where('action', 'santri.bsan.isi_survei_rasa_aman')->sole()->ip)->toBeNull();

    // Jawaban tidak lengkap → kembali dengan galat.
    $this->post("/survei-aman/{$kode}", ['jawaban' => ['kamar' => 4]])->assertRedirect("/survei-aman/{$kode}")->assertSessionHasErrors();

    jalankan(TutupSurveiRasaAman::class, admin(), ['id' => $buka->data['id']]);
    $this->post("/survei-aman/{$kode}", ['jawaban' => $jawaban])->assertSessionHasErrors('kode');
    expect(SurveiAmanJawaban::query()->count())->toBe(1);
});

dataset('halaman_pembinaan', [
    'tahfidz' => ['/admin/tahfidz'],
    'setoran' => ['/admin/setoran-hafalan'],
    'halaqah' => ['/admin/halaqah'],
    'target' => ['/admin/target-tahfidz'],
    'asrama' => ['/admin/asrama'],
    'gedung' => ['/admin/gedung-asrama'],
    'presensi asrama' => ['/admin/presensi-asrama'],
    'kejadian asrama' => ['/admin/kejadian-asrama'],
    'rekap disiplin' => ['/admin/rekap-disiplin'],
    'pelanggaran' => ['/admin/pelanggaran'],
    'konseling' => ['/admin/konseling'],
    'uks' => ['/admin/uks'],
    'pemeriksaan uks' => ['/admin/pemeriksaan-uks'],
    'jurnal kebiasaan' => ['/admin/jurnal-kebiasaan'],
    'ekskul' => ['/admin/ekskul'],
    'laporan perundungan' => ['/admin/laporan-perundungan'],
    'survei aman' => ['/admin/survei-aman'],
]);

it('halaman pembinaan terbuka untuk Super Admin', function (string $url) {
    app(PembinaanBawaanSeeder::class)->run();
    $unit = unit();
    santriUji($unit, kelasUji($unit));
    masukSebagai(admin());

    $this->get($url)->assertOk();
})->with('halaman_pembinaan');

it('peran dibatasi: santri tidak membuka halaman pembinaan; petugas UKS hanya UKS', function () {
    $unit = unit();

    masukSebagai(pengguna('santri', [$unit]));
    foreach (['/admin/tahfidz', '/admin/konseling', '/admin/uks', '/admin/laporan-perundungan'] as $url) {
        expect($this->get($url)->status())->toBe(403, $url);
    }

    masukSebagai(pengguna('petugas_uks', [$unit]));
    expect($this->get('/admin/uks')->status())->toBe(200)
        ->and($this->get('/admin/konseling')->status())->toBe(403)
        ->and($this->get('/admin/laporan-perundungan')->status())->toBe(403);
});

it('raport tahfidz PDF dapat diunduh pengelola tahfidz', function () {
    $unit = unit();
    $santri = santriUji($unit, kelasUji($unit), ['nama' => 'Hafidz Uji']);
    masukSebagai(admin());

    $resp = $this->get(route('filament.admin.pembinaan.raport-tahfidz', ['santri' => $santri->id]));
    $resp->assertOk();
    expect($resp->headers->get('content-type'))->toContain('application/pdf');
});
