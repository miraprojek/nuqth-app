<?php

use App\Actions\Impor\ImporPegawai;
use App\Actions\Impor\ImporSantri;
use App\Actions\Impor\ImporWali;
use App\Agent\ActionResult;
use App\Agent\ResultStatus;
use App\Enums\JenisImpor;
use App\Models\AuditLog;
use App\Models\ImporBatch;
use App\Models\KelasSantri;
use App\Models\Pegawai;
use App\Models\Santri;
use App\Models\User;
use App\Models\Wali;
use App\Support\Impor\BerkasImpor;
use App\Support\Impor\TemplateImpor;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Tulis berkas .xlsx berisi judul template + baris data.
 *
 * @param  list<array<string, mixed>>  $baris
 */
function berkasUji(JenisImpor $jenis, array $baris): string
{
    $path = tempnam(sys_get_temp_dir(), 'impor').'.xlsx';
    $kolom = TemplateImpor::kolom($jenis);
    $writer = new Writer;
    $writer->openToFile($path);
    $writer->addRow(Row::fromValues(array_map(fn (array $k): string => $k['judul'], array_values($kolom))));

    foreach ($baris as $b) {
        $writer->addRow(Row::fromValues(array_map(fn (string $kunci): mixed => $b[$kunci] ?? null, array_keys($kolom))));
    }

    $writer->close();

    return $path;
}

/** @return array<string, mixed> */
function barisSantri(int $i, array $tambah = []): array
{
    $keluarga = intdiv($i, 2); // setiap dua santri berbagi ayah (kakak-adik)

    return [
        'nis' => sprintf('26%04d', $i),
        'nama' => "Santri Impor {$i}",
        'jk' => $i % 2 ? 'P' : 'L',
        'tempat_lahir' => 'Bandung',
        'tanggal_lahir' => '2013-01-15',
        'nama_ayah' => "Ayah {$keluarga}",
        'hp_ayah' => sprintf('0812%08d', $keluarga),
        'nama_ibu' => "Ibu {$keluarga}",
        'hp_ibu' => sprintf('0813%08d', $keluarga),
        ...$tambah,
    ];
}

function imporSantri(User $actor, int $unitId, array $baris, bool $dryRun = false, bool $sebagian = false): ActionResult
{
    return jalankan(ImporSantri::class, $actor, [
        'unit_id' => $unitId,
        'nama_berkas' => 'santri.xlsx',
        'baris' => array_map(fn (array $b, int $i): array => ['_baris' => $i + 2, ...$b], $baris, array_keys($baris)),
        'simpan_sebagian' => $sebagian,
    ], $dryRun);
}

it('menulis template yang judulnya dikenali kembali oleh pembaca', function (JenisImpor $jenis) {
    $path = tempnam(sys_get_temp_dir(), 'tpl').'.xlsx';
    BerkasImpor::tulisTemplate($jenis, $path);

    expect(fn () => BerkasImpor::baca($jenis, $path, 'template.xlsx'))
        ->toThrow(ValidationException::class, 'tidak berisi data');
})->with([JenisImpor::Santri, JenisImpor::Wali, JenisImpor::Pegawai]);

it('menolak berkas tanpa kolom wajib dan berkas lebih dari 500 baris', function () {
    $path = tempnam(sys_get_temp_dir(), 'x').'.csv';
    file_put_contents($path, "nama,jk\nAhmad,L\n");
    expect(fn () => BerkasImpor::baca(JenisImpor::Santri, $path, 'x.csv'))->toThrow(ValidationException::class, 'NIS');

    $besar = berkasUji(JenisImpor::Santri, array_map(fn (int $i): array => barisSantri($i), range(1, 501)));
    expect(fn () => BerkasImpor::baca(JenisImpor::Santri, $besar, 'besar.xlsx'))->toThrow(ValidationException::class, '500');

    $unit = unit();
    expect(fn () => imporSantri(admin(), $unit->id, array_map(fn (int $i): array => barisSantri($i), range(1, 501))))
        ->toThrow(ValidationException::class);
});

it('"Periksa dulu" memberi laporan per baris tanpa menyimpan apa pun', function () {
    $unit = unit();
    santriUji($unit, attrs: ['nis' => '260002']);

    $hasil = imporSantri(admin(), $unit->id, [
        barisSantri(1),
        barisSantri(2),                         // NIS sudah ada → dilewati
        barisSantri(3, ['jk' => 'X']),          // galat
        barisSantri(4, ['nis' => '260001']),    // NIS ganda dalam berkas → galat
    ], dryRun: true);

    $laporan = collect($hasil->data['laporan'])->keyBy('baris');

    expect($hasil->dryRun)->toBeTrue()
        ->and($hasil->data['ringkasan'])->toMatchArray(['total' => 4, 'valid' => 1, 'dilewati' => 1, 'galat' => 2])
        ->and($laporan[3]['status'])->toBe('dilewati')
        ->and($laporan[4]['status'])->toBe('galat')
        ->and(implode(' ', $laporan[5]['pesan']))->toContain('baris 2')
        ->and(Santri::query()->count())->toBe(1)
        ->and(ImporBatch::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'impor.impor_santri')->count())->toBe(0);
});

it('tidak menyimpan apa pun bila ada galat kecuali "simpan sebagian" dicentang', function () {
    $unit = unit();
    $baris = [barisSantri(1), barisSantri(2, ['nama' => null])];

    $hasil = imporSantri(admin(), $unit->id, $baris);
    expect($hasil->data['disimpan'])->toBe(0)
        ->and(Santri::query()->count())->toBe(0);

    $hasil = imporSantri(admin(), $unit->id, $baris, sebagian: true);
    expect($hasil->data['disimpan'])->toBe(1)
        ->and(Santri::query()->count())->toBe(1)
        ->and(ImporBatch::query()->sole()->jumlah_galat)->toBe(1);
});

it('menggabungkan wali kakak-adik lewat nomor HP dan menempatkan ke kelas', function () {
    $unit = unit();
    $kelas = kelasUji($unit, nama: '7A');

    imporSantri(admin(), $unit->id, [
        barisSantri(0, ['kelas' => '7a']),
        barisSantri(1, ['kelas' => '7A']),
    ]);

    expect(Santri::query()->count())->toBe(2)
        ->and(Wali::query()->count())->toBe(2) // ayah + ibu dipakai bersama
        ->and(Wali::query()->where('nama', 'Ayah 0')->sole()->santri()->count())->toBe(2)
        ->and(KelasSantri::query()->where('kelas_id', $kelas->id)->count())->toBe(2)
        ->and(Wali::query()->where('nama', 'Ayah 0')->value('phone'))->toBe('6281200000000');
});

it('menolak NIK di berkas tanpa izin lihat_nik, dan satu entri audit per batch tanpa NIK', function () {
    $unit = unit();
    $kesiswaan = pengguna('wakil_kesiswaan', [$unit]);

    expect(fn () => imporSantri($kesiswaan, $unit->id, [barisSantri(1)]))->toThrow(AuthorizationException::class);

    imporSantri(admin(), $unit->id, [barisSantri(1, ['nik' => '3273012345678901']), barisSantri(2)]);

    $audit = AuditLog::query()->where('action', 'impor.impor_santri')->sole();
    expect(json_encode($audit->toArray()))->not->toContain('3273012345678901')
        ->and(Santri::query()->where('nis', '260001')->sole()->nik)->toBe('3273012345678901');
});

it('mengimpor pegawai: email yang sudah ada dilewati, akun baru wajib ganti sandi', function () {
    $unit = unit();
    User::factory()->create(['email' => 'lama@nuqth.test']);

    $hasil = jalankan(ImporPegawai::class, admin(), [
        'unit_id' => $unit->id,
        'nama_berkas' => 'pegawai.xlsx',
        'baris' => [
            ['_baris' => 2, 'name' => 'Ust. Baru', 'email' => 'BARU@nuqth.test', 'jenis' => 'Ustadz', 'status_kepegawaian' => 'Tidak Tetap'],
            ['_baris' => 3, 'name' => 'Ust. Lama', 'email' => 'lama@nuqth.test', 'jenis' => 'ustadz', 'status_kepegawaian' => 'tetap'],
            ['_baris' => 4, 'name' => 'Tendik', 'email' => 'tendik@nuqth.test', 'jenis' => 'tendik', 'status_kepegawaian' => 'honorer'],
        ],
    ]);

    expect($hasil->data['ringkasan'])->toMatchArray(['valid' => 2, 'dilewati' => 1, 'galat' => 0])
        ->and(Pegawai::query()->count())->toBe(2);

    $baru = User::query()->where('email', 'baru@nuqth.test')->sole();
    expect($baru->hasRole('ustadz'))->toBeTrue()
        ->and($baru->wajib_ganti_sandi)->toBeTrue()
        ->and(User::query()->where('email', 'tendik@nuqth.test')->sole()->hasRole('tendik'))->toBeTrue();
});

it('mengimpor wali dan menghubungkannya ke santri lewat NIS', function () {
    $unit = unit();
    $santri = santriUji($unit, attrs: ['nis' => 'A-1']);

    $hasil = jalankan(ImporWali::class, admin(), [
        'unit_id' => $unit->id,
        'nama_berkas' => 'wali.xlsx',
        'baris' => [
            ['_baris' => 2, 'nis_santri' => 'A-1', 'hubungan' => 'Ayah', 'nama' => 'Pak Ali', 'phone' => '0812 1111 2222', 'utama' => 'ya'],
            ['_baris' => 3, 'nis_santri' => 'TIDAK-ADA', 'hubungan' => 'ibu', 'nama' => 'Bu Ani'],
        ],
        'simpan_sebagian' => true,
    ]);

    expect($hasil->data['ringkasan'])->toMatchArray(['valid' => 1, 'galat' => 1])
        ->and($santri->wali()->wherePivot('is_utama', true)->value('nama'))->toBe('Pak Ali');
});

it('mengimpor 500 santri beserta walinya dari berkas Excel dalam waktu kurang dari 30 detik', function () {
    $unit = unit();
    $kelas = collect(range(1, 17))->map(fn (int $i) => kelasUji($unit, nama: "K{$i}", attrs: ['kapasitas' => 30]));
    $baris = array_map(fn (int $i): array => barisSantri($i, ['kelas' => 'K'.(intdiv($i, 30) + 1), 'nik' => sprintf('3273%012d', $i)]), range(0, 499));
    $path = berkasUji(JenisImpor::Santri, $baris);
    $admin = admin();

    $mulai = microtime(true);

    $data = BerkasImpor::baca(JenisImpor::Santri, $path, 'santri-500.xlsx');
    $hasil = jalankan(ImporSantri::class, $admin, ['unit_id' => $unit->id, 'nama_berkas' => 'santri-500.xlsx', 'baris' => $data]);

    $detik = microtime(true) - $mulai;

    expect($hasil->status)->toBe(ResultStatus::Ok)
        ->and($hasil->data['disimpan'])->toBe(500)
        ->and(Santri::query()->count())->toBe(500)
        ->and(Wali::query()->count())->toBe(500)
        ->and(KelasSantri::query()->count())->toBe(500)
        ->and($kelas->first()->jumlahAnggotaAktif())->toBe(30)
        ->and($detik)->toBeLessThan(30.0);

    fwrite(STDERR, sprintf("\n  Impor 500 santri: %.2f detik\n", $detik));
});
