<?php

use App\Actions\Ujian\SimpanKepanitiaan;
use App\Agent\Actor;
use App\Filament\Resources\UjianEvent\Pages\CetakEvent;
use App\Models\AuditLog;
use App\Models\UjianEventPeserta;
use App\Models\UjianRuangSesi;
use App\Support\Dokumen\DokumenAkademik;
use App\Support\Dokumen\DokumenUjian;
use App\Support\Dokumen\FontArab;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

/** Pusat cetak ujian (Tahap 12C-2, D-162): katalog per moda, PDF/XLSX, izin per jenis, audit tiap unduhan. */
function unduhCetak(int $event, string $jenis, string $format = 'pdf', array $q = []): TestResponse
{
    return test()->get(route('filament.admin.ujian.cetak', ['ujianEvent' => $event, 'jenis' => $jenis, 'format' => $format, ...$q]));
}

it('mencetak seluruh dokumen ujian tulis dan mencatat audit tiap unduhan', function () {
    $s = eventSiapUji();
    $e = $s['event']->id;
    jalankan(SimpanKepanitiaan::class, Actor::system(), ['ujian_event_id' => $e, 'panitia' => [['pegawai_id' => $s['pengampu']->id, 'jabatan' => 'Ketua', 'seksi' => 'Inti']]]);
    masukSebagai(pengguna('admin_unit', [$s['j']['tmi']->id], ['name' => 'Admin Cetak']));

    expect(array_keys(DokumenUjian::katalog($s['event'])))->toContain('jadwal-tulis', 'label-amplop', 'nominatif')->not->toContain('kartu-lisan');

    foreach (DokumenUjian::katalog($s['event']) as $jenis => $k) {
        foreach ($k[3] as $format) {
            $r = unduhCetak($e, $jenis, $format, ['kelas_id' => $s['j']['biasa']->id])->assertOk();
            expect($r->headers->get('Content-Type'))->toContain($format === 'pdf' ? 'pdf' : 'spreadsheet')
                ->and(substr((string) $r->getContent(), 0, 4))->toBe($format === 'pdf' ? '%PDF' : "PK\x03\x04");
        }
    }

    $sk = unduhCetak($e, 'sk-panitia');
    expect(AuditLog::query()->where('action', 'ujian.catat_cetak_ujian')->count())->toBe(array_sum(array_map(fn (array $k): int => count($k[3]), DokumenUjian::katalog($s['event']))) + 1);
    unduhCetak($e, 'kartu-lisan')->assertNotFound();
    unduhCetak($e, 'nominatif', 'pdf')->assertNotFound();

    // Bendahara: honor boleh, leger (nilai) tidak.
    masukSebagai(pengguna('bendahara', [$s['j']['tmi']->id]));
    unduhCetak($e, 'honor')->assertOk();
    unduhCetak($e, 'leger', 'pdf', ['kelas_id' => $s['j']['biasa']->id])->assertForbidden();
    masukSebagai(pengguna('ustadz', [$s['j']['tmi']->id]));
    unduhCetak($e, 'jadwal-tulis')->assertForbidden();
});

it('mencetak dokumen lisan dan menampilkan katalog sesuai izin', function () {
    $s = lisanJalanUji();
    $e = $s['event']->id;
    masukSebagai(pengguna('admin_unit', [$s['j']['tmi']->id]));

    foreach (['kelompok-lisan', 'rotasi-lisan', 'giliran-lisan', 'papan-pintu', 'blangko-penilaian', 'rekap-lisan', 'surat-tugas', 'tugas', 'rab'] as $jenis) {
        expect(substr((string) unduhCetak($e, $jenis)->assertOk()->getContent(), 0, 4))->toBe('%PDF');
    }

    foreach ([2, 4, 8] as $n) {
        unduhCetak($e, 'kartu-lisan', 'pdf', ['per_halaman' => $n])->assertOk();
    }

    unduhCetak($e, 'rekap-lisan', 'xlsx', ['majelis_id' => $s['majelis']->id])->assertOk();
    unduhCetak($e, 'jadwal-tulis')->assertNotFound();
    expect(AuditLog::query()->where('action', 'ujian.catat_cetak_ujian')->latest('id')->value('after'))
        ->toMatchArray(['jenis' => 'rekap-lisan', 'format' => 'xlsx', 'rincian' => ['majelis_id' => $s['majelis']->id]]);

    Livewire::test(CetakEvent::class, ['record' => $e])->assertOk()
        ->assertSee('Kartu giliran peserta lisan')->assertSee('Belum bernomor')->assertDontSee('Jadwal ujian tulis');

    masukSebagai(pengguna('bendahara', [$s['j']['tmi']->id]));
    Livewire::test(CetakEvent::class, ['record' => $e])->assertOk()->assertSee('Draf RAB')->assertDontSee('Rekap nilai majelis lisan');
});

it('tidak menyisakan halaman yatim pada daftar hadir dan berita acara 1, 20, dan 40 peserta', function (int $n, int $hadir, int $acara) {
    $s = eventSiapUji();
    $rs = UjianRuangSesi::query()->create(['ujian_event_id' => $s['event']->id, 'tanggal' => '2026-12-15', 'sesi_ke' => 1, 'ruang_id' => $s['ruang'][0]->id,
        'mulai' => '07:30', 'selesai' => '09:00', 'berita_acara' => ['catatan' => 'Tertib & lancar <b>sekali</b>'], 'ba_final_pada' => now()]);
    $peserta = array_map(fn (int $i): array => ['no' => sprintf('PAS-%04d', $i), 'nama' => "Peserta Ujian {$i}", 'kelas' => '4A', 'kursi' => $i, 'kehadiran' => $i % 2 ? 'alpa' : 'hadir'], range(1, $n));
    $data = ['event' => $s['event'], 'judul' => 'Uji', 'kop' => DokumenAkademik::kop($s['event']->unit_id), 'lanskap' => false, 'fontArab' => FontArab::berkas(),
        'ruang' => [['rs' => $rs->fresh('ruang'), 'peserta' => $peserta, 'jadwal' => 'Fiqih tk 4', 'pengawas' => 'Ustadz A', 'daftarPengawas' => [['nama' => 'Ustadz A', 'nomor' => 'NIY. 1']], 'ttd' => null]]];

    expect(halamanPdf(Pdf::loadView('dokumen.ujian.daftar-hadir', $data)->setPaper('a4')->output()))->toBe($hadir)
        ->and(halamanPdf(Pdf::loadView('dokumen.ujian.berita-acara', $data)->setPaper('a4')->output()))->toBe($acara)
        ->and(view('dokumen.ujian.berita-acara', $data)->render())->toContain('&lt;b&gt;sekali')->not->toContain('<b>sekali');
})->with([[1, 1, 1], [20, 1, 1], [40, 2, 2]]);

it('mencetak denah, nomor meja, dan daftar hadir pengawas dengan izin dan cakupan unit', function () {
    $s = eventSiapUji();
    $e = $s['event']->id;
    foreach (UjianEventPeserta::query()->where('ujian_event_id', $e)->orderBy('id')->get() as $i => $p) {
        $p->forceFill(['ruang_id' => $s['ruang'][intdiv($i, 2)]->id, 'kursi' => $i % 2 + 1])->save();
    }
    masukSebagai(pengguna('admin_unit', [$s['j']['tmi']->id]));

    expect(halamanPdf((string) unduhCetak($e, 'denah-ruang')->assertOk()->getContent()))->toBe(2)
        ->and(halamanPdf((string) unduhCetak($e, 'nomor-meja')->assertOk()->getContent()))->toBe(1);
    unduhCetak($e, 'hadir-pengawas', 'pdf', ['tanggal' => '2026-12-15'])->assertOk();
    expect(AuditLog::query()->where('action', 'ujian.catat_cetak_ujian')->count())->toBe(3);

    masukSebagai(pengguna('ustadz', [$s['j']['tmi']->id]));
    foreach (['hadir-pengawas', 'denah-ruang', 'nomor-meja'] as $jenis) {
        unduhCetak($e, $jenis)->assertForbidden();
    }
    masukSebagai(pengguna('admin_unit', [$s['j']['smk']->id]));
    unduhCetak($e, 'denah-ruang')->assertNotFound();
});
