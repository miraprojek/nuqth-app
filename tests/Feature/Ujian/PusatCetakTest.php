<?php

use App\Actions\Ujian\SimpanKepanitiaan;
use App\Agent\Actor;
use App\Filament\Resources\UjianEvent\Pages\CetakEvent;
use App\Models\AuditLog;
use App\Support\Dokumen\DokumenUjian;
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
