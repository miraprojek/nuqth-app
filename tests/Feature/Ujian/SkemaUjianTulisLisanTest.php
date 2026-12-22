<?php

use App\Actions\Akademik\BuatMapel;
use App\Enums\Kesukaran;
use App\Enums\RumpunMapel;
use App\Enums\StatusNaskah;
use App\Models\Mapel;
use App\Models\UjianNaskah;
use App\Models\UjianTulisJadwal;
use App\Support\Peran;
use Illuminate\Support\Facades\DB;

/* Tahap 12C-2 (1/11): kolom mapel baru, kunci PG terenkripsi, dan pemetaan izin. */

it('menyimpan kesukaran dan tanda non-tulis mapel lewat Action', function () {
    $d = duaJalurUji();
    $id = jalankan(BuatMapel::class, admin(), [
        'unit_id' => $d['tmi']->id, 'kode' => 'NAHW', 'nama' => 'Nahwu', 'kelompok' => 'diniyah', 'kkm' => 70,
        'bahasa_pengantar' => 'indonesia', 'kesukaran' => 'berat', 'non_tulis' => true,
    ])->data['id'];

    $mapel = Mapel::query()->withoutGlobalScopes()->findOrFail($id);
    expect($mapel->kesukaran)->toBe(Kesukaran::Berat)->and($mapel->kesukaran->bobot())->toBe(3)->and($mapel->non_tulis)->toBeTrue();
});

it('menyimpan kunci PG naskah terenkripsi dan tidak pernah ikut serialisasi', function () {
    $d = duaJalurUji();
    $mapel = mapelRumpun($d['tmi'], RumpunMapel::KepesantrenanTmi, 'FQH');
    $event = DB::table('ujian_event')->insertGetId([
        'unit_id' => $d['tmi']->id, 'tahun_ajaran_id' => $d['biasa']->tahun_ajaran_id, 'semester' => 1, 'jenis_ujian' => 'PAS', 'nama' => 'PAS',
        'moda_utama' => 'tulis', 'jalur' => 'pondok_tmi', 'pola_no_peserta' => '{URUT:4}', 'tanggal_mulai' => '2026-12-14', 'tanggal_selesai' => '2026-12-20',
        'status' => 'draft', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $jadwal = UjianTulisJadwal::query()->create(['ujian_event_id' => $event, 'mapel_id' => $mapel->id, 'tingkat' => 4, 'tanggal' => '2026-12-14',
        'sesi_ke' => 1, 'mulai' => '2026-12-14 07:30', 'selesai' => '2026-12-14 09:00']);
    $naskah = UjianNaskah::query()->create(['ujian_tulis_jadwal_id' => $jadwal->id, 'status' => StatusNaskah::Belum, 'kunci_pg' => ['1' => 'A', '2' => 'C']]);

    expect(DB::table('ujian_naskah')->value('kunci_pg'))->not->toContain('"A"')
        ->and($naskah->fresh()?->kunci_pg)->toBe(['1' => 'A', '2' => 'C'])
        ->and($naskah->toArray())->not->toHaveKey('kunci_pg');
});

it('memetakan izin ujian tulis dan lisan ke peran yang tepat', function () {
    $izin = fn (string $peran): array => Peran::izinBawaan($peran);

    expect($izin('wakil_kurikulum'))->toContain('nilai.sinkron_ujian', 'ujian_naskah.telaah', 'ujian_lisan.kelola', 'ujian_event.honor')
        ->and($izin('admin_unit'))->toContain('ujian_naskah.telaah', 'ujian_lisan.kelola', 'ujian_event.honor')->not->toContain('nilai.sinkron_ujian', 'ujian_naskah.susun')
        ->and($izin('ustadz'))->toContain('ujian_naskah.susun')->not->toContain('ujian_naskah.telaah', 'ujian_lisan.view')
        ->and($izin('bendahara'))->toContain('ujian_event.honor')->not->toContain('ujian_event.kelola')
        ->and($izin('mudir'))->toContain('ujian_naskah.view', 'ujian_lisan.view')->not->toContain('ujian_lisan.kelola');
});
