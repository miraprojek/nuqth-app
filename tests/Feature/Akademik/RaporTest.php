<?php

use App\Actions\Akademik\Nilai\BukaKunciNilai;
use App\Actions\Akademik\Nilai\FinalkanNilai;
use App\Actions\Akademik\Nilai\SimpanNilai;
use App\Actions\Akademik\Rapor\AturPengaturanRapor;
use App\Actions\Akademik\Rapor\CetakRaporKelas;
use App\Actions\Akademik\Rapor\FinalkanRapor;
use App\Actions\Akademik\Rapor\SimpanCatatanRapor;
use App\Actions\Akademik\Rapor\TerbitkanRapor;
use App\Actions\Akademik\Skl\CabutSkl;
use App\Actions\Akademik\Skl\TerbitkanSkl;
use App\Agent\ResultStatus;
use App\Agent\Risk;
use App\Enums\Semester;
use App\Enums\StatusCetak;
use App\Enums\StatusRapor;
use App\Jobs\CetakRaporKelasJob;
use App\Models\PengaturanRapor;
use App\Models\Rapor;
use App\Models\RaporCetak;
use App\Models\Skl;
use App\Queries\Akademik\DataRapor;
use App\Support\Dokumen\DokumenAkademik;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use OpenSpout\Reader\XLSX\Reader;

beforeEach(function () {
    hariUji();
    Storage::fake('local');
});

/**
 * Kelas dengan nilai final semua mapel. Wali kelas = ustadz pengampu.
 *
 * @return array<string, mixed>
 */
function kelasFinal(int $jumlah = 3, ?array $angka = null): array
{
    $k = kelasNilai($jumlah);
    $k['kelas']->update(['wali_kelas_id' => $k['ustadz']->id]);
    $angka ??= array_map(fn (int $i): int => 60 + ($i * 10) % 40, range(0, $jumlah - 1));
    jalankan(SimpanNilai::class, admin(), ['mapel_kelas_id' => $k['mk']->id, 'semester' => 1, 'entri' => entriNilai($k['santri'], $k['komponen'], $angka)]);
    jalankan(FinalkanNilai::class, admin(), ['mapel_kelas_id' => $k['mk']->id, 'semester' => 1]);

    return $k;
}

it('menolak finalisasi rapor bila ada mapel belum final', function () {
    $k = kelasNilai(2);
    $k['kelas']->update(['wali_kelas_id' => $k['ustadz']->id]);
    $k['ustadz']->user->assignRole('wali_kelas');

    expect(fn () => jalankan(FinalkanRapor::class, $k['ustadz']->user, ['kelas_id' => $k['kelas']->id, 'semester' => 1]))
        ->toThrow(ValidationException::class, 'belum final');
});

it('wali kelas mengisi catatan, memfinalkan (snapshot), lalu rapor terbit bernomor dan terkunci', function () {
    $k = kelasFinal(3);
    $wali = $k['ustadz']->user->assignRole('wali_kelas');

    jalankan(SimpanCatatanRapor::class, $wali, ['kelas_id' => $k['kelas']->id, 'semester' => 1, 'santri_id' => $k['santri'][0]->id,
        'predikat_sikap' => 'baik', 'sikap' => 'Santun', 'catatan_wali_kelas' => 'Tingkatkan hafalan.']);

    $hasil = jalankan(FinalkanRapor::class, $wali, ['kelas_id' => $k['kelas']->id, 'semester' => 1]);
    expect($hasil->data['difinalkan'])->toBe(3);

    $rapor = Rapor::query()->where('santri_id', $k['santri'][2]->id)->firstOrFail();
    expect($rapor->status)->toBe(StatusRapor::Final)
        ->and($rapor->data['mapel'][0]['nilai'])->toEqual(80.0)
        ->and($rapor->data['peringkat'])->toBe(1)
        ->and($rapor->data['mapel'][0]['predikat'])->toBe('B');

    // Rapor final mengunci catatan & nilai.
    expect(fn () => jalankan(SimpanCatatanRapor::class, $wali, ['kelas_id' => $k['kelas']->id, 'semester' => 1, 'santri_id' => $k['santri'][0]->id, 'sikap' => 'X']))
        ->toThrow(ValidationException::class);

    // Wali kelas tidak boleh menerbitkan; agent R2 butuh persetujuan.
    expect(fn () => jalankan(TerbitkanRapor::class, $wali, ['kelas_id' => $k['kelas']->id, 'semester' => 1]))->toThrow(AuthorizationException::class);
    expect(jalankan(TerbitkanRapor::class, agentActor(Risk::R1), ['kelas_id' => $k['kelas']->id, 'semester' => 1])->status)->toBe(ResultStatus::Rejected);

    jalankan(TerbitkanRapor::class, pengguna('wakil_kurikulum', [$k['unit']]), ['kelas_id' => $k['kelas']->id, 'semester' => 1]);
    expect(Rapor::query()->where('status', 'terbit')->count())->toBe(3)
        ->and(Rapor::query()->orderBy('id')->value('nomor'))->toStartWith('RPT/SMP/2026-2027/1/');

    // Nilai tidak bisa dibuka lagi setelah rapor terbit.
    expect(fn () => jalankan(BukaKunciNilai::class, admin(), ['mapel_kelas_id' => $k['mk']->id, 'semester' => 1, 'alasan' => 'Koreksi nilai PAS']))
        ->toThrow(ValidationException::class, 'terbit');
});

it('ustadz yang bukan wali kelas tidak bisa memfinalkan rapor kelas lain', function () {
    $k = kelasFinal(1);
    $lain = ustadzUji($k['unit'], 'Ustadz Lain');
    $lain->user->assignRole('wali_kelas');

    expect(fn () => jalankan(FinalkanRapor::class, $lain->user, ['kelas_id' => $k['kelas']->id, 'semester' => 1]))
        ->toThrow(AuthorizationException::class);
});

it('cetak rapor kelas masuk antrean setelah commit', function () {
    Queue::fake();
    $k = kelasFinal(2);

    $hasil = jalankan(CetakRaporKelas::class, admin(), ['kelas_id' => $k['kelas']->id, 'semester' => 1]);

    Queue::assertPushed(CetakRaporKelasJob::class, fn (CetakRaporKelasJob $j): bool => $j->raporCetakId === $hasil->data['rapor_cetak_id']);
    expect(RaporCetak::query()->first()->status)->toBe(StatusCetak::Antre);

    // Permintaan kedua saat masih antre tidak menggandakan pekerjaan.
    expect(jalankan(CetakRaporKelas::class, admin(), ['kelas_id' => $k['kelas']->id, 'semester' => 1])->changedNothing())->toBeTrue();
});

it('job membuat PDF rapor 1 kelas (30 santri) di bawah 60 detik', function () {
    $k = kelasFinal(30);
    jalankan(FinalkanRapor::class, admin(), ['kelas_id' => $k['kelas']->id, 'semester' => 1]);

    $mulai = microtime(true);
    // QUEUE_CONNECTION=sync di pengujian: job berjalan langsung setelah commit.
    $hasil = jalankan(CetakRaporKelas::class, admin(), ['kelas_id' => $k['kelas']->id, 'semester' => 1]);
    $detik = microtime(true) - $mulai;

    $cetak = RaporCetak::query()->findOrFail($hasil->data['rapor_cetak_id']);
    expect($cetak->status)->toBe(StatusCetak::Selesai)
        ->and($cetak->jumlah)->toBe(30)
        ->and($detik)->toBeLessThan(60.0)
        ->and($cetak->durasi_ms)->toBeLessThan(60_000);

    $pdf = Storage::disk('local')->get($cetak->path);
    expect($pdf)->toStartWith('%PDF')
        ->and(substr_count($pdf, '/Type /Page'))->toBeGreaterThanOrEqual(30);
});

it('template diniyah Arab RTL ikut pengaturan rapor unit', function () {
    $k = kelasFinal(2);
    jalankan(AturPengaturanRapor::class, admin(), [
        'unit_id' => $k['unit']->id, 'template' => 'diniyah', 'bahasa' => 'arab', 'judul_arab' => 'كشف الدرجات', 'angka_arab' => true,
        'predikat' => [
            ['min' => 85, 'kode' => 'A', 'label' => 'Istimewa', 'label_arab' => 'ممتاز'],
            ['min' => 0, 'kode' => 'B', 'label' => 'Baik', 'label_arab' => 'جيد'],
        ],
    ]);

    $html = view('dokumen.rapor-diniyah', [
        'rapor' => [['data' => app(DataRapor::class)->snapshot(app(DataRapor::class)->kelas($k['kelas'], Semester::Ganjil), $k['santri'][0]->id), 'draf' => true, 'nomor' => null, 'predikat_sikap' => null, 'sikap' => null, 'catatan' => null]],
        'pengaturan' => PengaturanRapor::untukUnit($k['unit']->id),
        'tanggal' => '14 Desember 2026',
        'pondok' => ['nama' => 'Pondok Uji', 'alamat' => '', 'telepon' => '', 'email' => '', 'kota' => '', 'logo' => null, 'yayasan' => null],
        'fontArab' => ['regular' => '', 'bold' => ''],
        'kop' => DokumenAkademik::kop($k['unit']->id),
    ])->render();

    // Teks Arab dibentuk (Presentation Forms) dan angka memakai digit Arab-Indik.
    expect($html)->toContain('lang="ar"')
        ->and(preg_match('/[\x{FE70}-\x{FEFC}]/u', $html))->toBe(1)
        ->and($html)->toContain('٦٠');

    $pdf = app(DokumenAkademik::class)->raporKelas($k['kelas'], Semester::Ganjil);
    expect($pdf)->toStartWith('%PDF');
});

it('legger PDF & Excel memuat semua santri dan mapel', function () {
    $k = kelasFinal(3);
    $dok = app(DokumenAkademik::class);

    expect($dok->leggerPdf($k['kelas'], Semester::Ganjil))->toStartWith('%PDF');

    $path = $dok->leggerExcel($k['kelas'], Semester::Ganjil);
    $baris = [];
    $reader = new Reader;
    $reader->open($path);
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $baris[] = $row->toArray();
        }
    }
    $reader->close();
    @unlink($path);

    expect($baris)->toHaveCount(5)
        ->and($baris[1][3])->toContain('KKM 70')
        ->and($baris[4][2])->toBe($k['santri'][2]->nama);
});

it('menerbitkan SKL ber-QR yang bisa diverifikasi publik tanpa data sensitif, lalu dicabut', function () {
    $k = kelasFinal(1);
    $k['santri'][0]->update(['tanggal_lahir' => '2012-03-04', 'tempat_lahir' => 'Garut']);
    jalankan(FinalkanRapor::class, admin(), ['kelas_id' => $k['kelas']->id, 'semester' => 1]);

    expect(fn () => jalankan(TerbitkanSkl::class, santriUji($k['unit']) ? admin() : admin(), ['santri_id' => santriUji($k['unit'])->id, 'tanggal_lulus' => '2027-06-01']))
        ->toThrow(ValidationException::class, 'rapor final');

    $hasil = jalankan(TerbitkanSkl::class, admin(), ['santri_id' => $k['santri'][0]->id, 'tanggal_lulus' => '2027-06-01']);
    $skl = Skl::query()->findOrFail($hasil->data['skl_id']);
    expect($skl->nomor)->toBe('SKL/SMP/2027/0001')
        ->and($skl->kode_verifikasi)->toMatch('/^[A-Z2-9]{10}$/');

    // Satu SKL aktif per santri.
    expect(fn () => jalankan(TerbitkanSkl::class, admin(), ['santri_id' => $k['santri'][0]->id, 'tanggal_lulus' => '2027-06-01']))
        ->toThrow(ValidationException::class, 'sudah terbit');

    $this->get('/verifikasi/'.$skl->kode_verifikasi)
        ->assertOk()
        ->assertSee('Dokumen sah')
        ->assertSee($k['santri'][0]->nama)
        ->assertDontSee($k['santri'][0]->nis)
        ->assertDontSee('2012')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    expect(app(DokumenAkademik::class)->skl($skl))->toStartWith('%PDF');

    expect(jalankan(CabutSkl::class, agentActor(Risk::R3), ['skl_id' => $skl->id, 'alasan' => 'Salah penulisan nama'])->status)->toBe(ResultStatus::Rejected);
    jalankan(CabutSkl::class, admin(), ['skl_id' => $skl->id, 'alasan' => 'Salah penulisan nama']);

    $this->get('/verifikasi/'.$skl->kode_verifikasi)->assertOk()->assertSee('Dokumen dicabut');
    $this->get('/verifikasi/TIDAKADA99')->assertNotFound()->assertSee('Tidak ditemukan');
});
