<?php

use App\Actions\Akademik\AturIntegrasiMapel;
use App\Actions\Akademik\Nilai\FinalkanNilai;
use App\Actions\Akademik\Nilai\SimpanNilai;
use App\Enums\RumpunMapel;
use App\Enums\Semester;
use App\Models\AuditLog;
use App\Models\KelasSantri;
use App\Models\KomponenNilai;
use App\Models\MapelIntegrasi;
use App\Models\MapelKelas;
use App\Models\Unit;
use App\Queries\Akademik\DataRapor;
use App\Queries\Akademik\LembarNilai;
use App\Support\Dokumen\DokumenAkademik;
use Illuminate\Validation\ValidationException;

/* Tahap 12B: nilai umum satu sumber (rombel formal), rapor pondok membacanya lewat periode setara. */

function komponenUji(Unit $unit): array
{
    foreach (KomponenNilai::BAWAAN as $i => $k) {
        KomponenNilai::query()->firstOrCreate(['unit_id' => $unit->id, 'kode' => $k['kode']], [...$k, 'urutan' => $i + 1, 'is_aktif' => true]);
    }

    return KomponenNilai::query()->where('unit_id', $unit->id)->pluck('id', 'kode')->map(fn ($id): int => (int) $id)->all();
}

function isiNilai(MapelKelas $mk, array $santri, float $angka): void
{
    $komponen = komponenUji($mk->kelas->unit);
    $berlaku = array_column(app(LembarNilai::class)->untuk($mk, Semester::Ganjil)['komponen'], 'id');
    $entri = [];

    foreach ($santri as $s) {
        foreach (array_intersect($komponen, $berlaku) as $id) {
            $entri[] = ['santri_id' => $s->id, 'komponen_nilai_id' => $id, 'angka' => $angka];
        }
    }

    jalankan(SimpanNilai::class, admin(), ['mapel_kelas_id' => $mk->id, 'semester' => 1, 'entri' => $entri]);
}

function raporUji(): array
{
    $d = duaJalurUji();
    $d['santri'] = santriUji($d['tmi'], $d['biasa'], ['nama' => 'Ahmad Ganda']);
    KelasSantri::query()->create(['kelas_id' => $d['formal']->id, 'santri_id' => $d['santri']->id, 'tahun_ajaran_id' => $d['formal']->tahun_ajaran_id, 'status' => 'aktif', 'mulai' => '2026-07-13']);
    komponenUji($d['tmi']);
    komponenUji($d['smk']);
    $mk = fn ($kelas, $mapel) => MapelKelas::query()->create(['kelas_id' => $kelas->id, 'mapel_id' => $mapel->id, 'jam_per_minggu' => 2]);
    $d['mkNahwu'] = $mk($d['biasa'], mapelRumpun($d['tmi'], RumpunMapel::KepesantrenanTmi, 'NHW', ['nama' => 'An-Nahwu']));
    $d['mkMtk'] = $mk($d['formal'], mapelRumpun($d['smk'], RumpunMapel::UmumTerintegrasi, 'MTK', ['nama' => 'Matematika']));
    $d['mkIng'] = $mk($d['formal'], mapelRumpun($d['smk'], RumpunMapel::UmumTerintegrasi, 'ING', ['nama' => 'Bahasa Inggris']));
    $mk($d['formal'], mapelRumpun($d['smk'], RumpunMapel::KejuruanFormal, 'JAR', ['nama' => 'Jaringan Dasar']));

    return $d;
}

it('Rapor Pondok menarik mapel umum dari rombel formal tanpa mengubah rata-rata pondok; Rapor Formal hanya formal', function () {
    $d = raporUji();
    isiNilai($d['mkNahwu'], [$d['santri']], 80);
    isiNilai($d['mkMtk'], [$d['santri']], 90);

    $pondok = app(DataRapor::class)->kelas($d['biasa'], Semester::Ganjil);
    $baris = $pondok['santri'][0];
    $mtk = collect($baris['umum'])->firstWhere('nama', 'Matematika');

    expect(array_column($pondok['mapel'], 'nama'))->toBe(['An-Nahwu'])
        ->and($baris['rata'])->toBe(80.0)
        ->and(array_column($baris['umum'], 'nama'))->toEqualCanonicalizing(['Matematika', 'Bahasa Inggris'])
        ->and($mtk)->nilai->toBe(90.0)->rombel->toBe('X TKJ 1')->final->toBeFalse()
        ->and($baris['rata_umum'])->toBe(90.0);

    $formal = app(DataRapor::class)->kelas($d['formal'], Semester::Ganjil);
    expect(array_column($formal['mapel'], 'nama'))->not->toContain('An-Nahwu')->and($formal['santri'][0]['umum'])->toBe([]);

    // Snapshot & PDF memuat bagian umum.
    expect(app(DataRapor::class)->snapshot($pondok, $d['santri']->id)['umum'])->toHaveCount(2)
        ->and(app(DokumenAkademik::class)->raporKelas($d['biasa'], Semester::Ganjil))->toStartWith('%PDF');
});

it('mapel tumpang tindih memakai nilai formal: input ganda ditolak dan tidak tampil dua kali', function () {
    $d = raporUji();
    $english = mapelRumpun($d['tmi'], RumpunMapel::KepesantrenanTmi, 'RDG', ['nama' => 'Reading']);
    $mkReading = MapelKelas::query()->create(['kelas_id' => $d['biasa']->id, 'mapel_id' => $english->id, 'jam_per_minggu' => 2]);

    $hasil = jalankan(AturIntegrasiMapel::class, admin(), ['mapel_id' => $english->id, 'tahun_ajaran' => '2026/2027', 'mode' => 'nilai_rujukan', 'induk_ids' => [$d['mkIng']->mapel_id]]);
    expect($hasil->isOk())->toBeTrue()->and(AuditLog::query()->where('action', 'like', '%integrasi%')->exists())->toBeTrue();

    isiNilai($d['mkIng'], [$d['santri']], 85);
    jalankan(FinalkanNilai::class, admin(), ['mapel_kelas_id' => $d['mkIng']->id, 'semester' => 1]);

    $rekap = app(DataRapor::class)->kelas($d['biasa'], Semester::Ganjil);
    expect($rekap['santri'][0]['nilai'][$mkReading->id]['nilai'])->toBe(85.0)
        ->and(collect($rekap['mapel'])->firstWhere('nama', 'Reading')['final'])->toBeTrue()
        ->and(array_column($rekap['santri'][0]['umum'], 'nama'))->toBe(['Matematika'])
        ->and(fn () => isiNilai($mkReading, [$d['santri']], 70))->toThrow(ValidationException::class, 'Bahasa Inggris');
});

it('hanya menerima pemetaan integrasi yang masuk akal', function () {
    $d = raporUji();
    $dictation = mapelRumpun($d['tmi'], RumpunMapel::KepesantrenanTmi, 'DIC', ['bobot_sks' => 0]);
    $atur = fn (int $mapel, string $mode, array $induk) => jalankan(AturIntegrasiMapel::class, admin(), ['mapel_id' => $mapel, 'tahun_ajaran' => '2026/2027', 'mode' => $mode, 'induk_ids' => $induk]);

    expect($atur($dictation->id, 'terintegrasi', [$d['mkNahwu']->mapel_id])->isOk())->toBeTrue()
        ->and(MapelIntegrasi::query()->count())->toBe(1)
        ->and(fn () => $atur($d['mkNahwu']->mapel_id, 'terintegrasi', [$dictation->id]))->toThrow(ValidationException::class, '0 SKS')
        ->and(fn () => $atur($dictation->id, 'terintegrasi', [$dictation->id]))->toThrow(ValidationException::class)
        ->and(fn () => $atur($d['mkNahwu']->mapel_id, 'nilai_rujukan', [$dictation->id]))->toThrow(ValidationException::class)
        ->and($atur($dictation->id, 'terintegrasi', [])->isOk())->toBeTrue()
        ->and(MapelIntegrasi::query()->count())->toBe(0);
});
