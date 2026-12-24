<?php

use App\Enums\Semester;
use App\Models\Evoting;
use App\Models\EvotingPemilih;
use App\Models\GajiPeriode;
use App\Models\GajiSlip;
use App\Models\GajiSlipItem;
use App\Models\IzinSantri;
use App\Models\PengaturanRapor;
use App\Models\Ruang;
use App\Models\Santri;
use App\Models\SuratKeluar;
use App\Queries\Akademik\DataRapor;
use App\Support\Dokumen\DokumenAkademik;
use App\Support\Dokumen\DokumenLayanan;
use App\Support\Dokumen\DokumenSantri;
use App\Support\Keuangan\DokumenKeuangan;
use App\Support\Laporan\LaporanKehadiran;
use Illuminate\Database\Eloquent\Collection;

it('24 templat Sesi 2 memakai kerangka resmi, bukan HTML dan @page sendiri (D-234)', function (string $templat) {
    $isi = file_get_contents(resource_path("views/dokumen/{$templat}.blade.php"));

    expect($isi)->toMatch("/@extends\('dokumen\._layout-dokumen'\)|@include\('dokumen\.ujian\._lembar'/")
        ->not->toContain('<html')->not->toContain('@page');
})->with([
    'kwitansi', 'kwitansi-donasi', 'slip-gaji', 'laporan-keuangan', 'laporan-kehadiran', 'surat-izin', 'surat-keluar', 'surat-mutasi',
    'surat-panggilan', 'buku-induk', 'bukti-spmb', 'skl', 'legger', 'rapor-diniyah', 'rapor-nasional', 'raport-tahfidz', 'rpp', 'idad',
    'bukti-cbt', 'rekap-cbt', 'leger-cbt', 'label-ruang', 'kartu-pemilih', 'potensi/kartu',
]);

/** @return Collection<int, EvotingPemilih> */
function pemilihContoh(int $jumlah): Collection
{
    return new Collection(array_map(function (): EvotingPemilih {
        $p = new EvotingPemilih;
        $p->kode = 'AB12-CD34';
        $p->sudah_memilih = false;

        return $p->setRelation('santri', (new Santri(['nama' => 'Muhammad Abdurrahman Al-Fatih']))->setRelation('kelas', null))->setRelation('user', null);
    }, $jumlah > 0 ? range(1, $jumlah) : []));
}

it('lembar potong: 6 label ruang dan 15 kartu pemilih per A4', function () {
    $dok = app(DokumenLayanan::class);
    $ruang = fn (int $n): Collection => new Collection(array_map(function (int $i): Ruang {
        $r = new Ruang;
        $r->forceFill(['nama' => "Ruang {$i}", 'kode' => "R-{$i}", 'kode_lapor' => "kode{$i}"]);

        return $r;
    }, range(1, $n)));
    $kartu = fn (int $n): int => halamanPdf($dok->kartuPemilih((new Evoting(['judul' => 'Pemilihan Ketua']))->setRelation('pemilih', pemilihContoh($n))));

    expect(halamanPdf($dok->labelRuang($ruang(6))))->toBe(1)
        ->and(halamanPdf($dok->labelRuang($ruang(7))))->toBe(2)
        ->and($kartu(0))->toBe(1)->and($kartu(15))->toBe(1)->and($kartu(16))->toBe(2);
});

it('slip gaji setengah A4 satu halaman, item banyak menyambung', function (int $item, int $halaman) {
    $s = new GajiSlip;
    $s->forceFill(['nomor' => 'SLIP/001', 'bruto' => 1_000_000, 'potongan' => 0, 'neto' => 1_000_000, 'jam_mengajar' => 10, 'hari_hadir' => 20]);
    $s->setRelation('periode', (new GajiPeriode)->forceFill(['tahun' => 2026, 'bulan' => 12]))->setRelation('pegawai', null);
    $s->setRelation('item', new Collection(array_map(
        fn (int $i): GajiSlipItem => (new GajiSlipItem)->forceFill(['jenis' => 'pendapatan', 'nama' => "Tunjangan {$i}", 'qty' => 1, 'tarif' => 1000, 'jumlah' => 1000, 'urutan' => $i]),
        range(1, $item),
    )));

    expect(halamanPdf(app(DokumenKeuangan::class)->slipGaji($s)))->toBe($halaman);
})->with([[3, 1], [20, 2]]);

it('surat izin A5 tetap satu halaman walau keperluan panjang', function () {
    $santri = santriUji($u = unit(), kelasUji($u));
    $izin = new IzinSantri;
    $izin->forceFill([
        'nomor' => '001/IZN/2026', 'jenis' => 'keluar', 'keperluan' => str_repeat('Menghadiri acara keluarga besar di luar kota. ', 4),
        'tujuan' => 'Kabupaten Trenggalek', 'penjemput' => 'Bapak kandung', 'mulai' => '2026-12-14 08:00:00', 'rencana_kembali' => '2026-12-14 16:00:00',
    ]);
    $izin->setRelation('santri', $santri)->setRelation('unit', $u)->setRelation('pemutus', null);

    expect(halamanPdf(app(DokumenSantri::class)->suratIzin($izin)))->toBe(1);
});

it('surat keluar draf satu halaman, surat panjang menyambung bersama alinea penutup', function (int $alinea, int $halaman) {
    $s = new SuratKeluar;
    $s->forceFill([
        'perihal' => 'Pemberitahuan', 'tujuan' => 'Wali Santri', 'tanggal' => '2026-12-14', 'status' => 'draf',
        'isi' => implode("\n\n", array_fill(0, $alinea, str_repeat('Kami sampaikan pemberitahuan resmi kepada seluruh wali santri mengenai kegiatan pondok. ', 4))),
    ]);
    $s->setRelation('santri', null);

    expect(halamanPdf(app(DokumenLayanan::class)->suratKeluar($s)))->toBe($halaman);
})->with([[2, 1], [20, 3]]);

it('rekap kehadiran: potret per santri, lanskap per kelas, kepala berulang', function (string $mode, int $jumlah, int $halaman) {
    $baris = ['nis' => '1260001', 'nama' => 'Muhammad Abdurrahman Al-Fatih', 'unit' => 'SMP', 'kelas' => '7A', 'santri' => 30, 'hari_efektif' => 20,
        'hadir' => 15, 'sakit' => 1, 'izin' => 1, 'alpa' => 1, 'dispensasi' => 0, 'belum_tercatat' => 2, 'persen' => 83.3];
    $pdf = app(LaporanKehadiran::class)->pdf(['mode' => $mode, 'judul' => 'Rekap Kehadiran', 'periode' => 'Desember 2026', 'baris' => array_fill(0, $jumlah, $baris)]);

    expect(halamanPdf($pdf))->toBe($halaman);
})->with([['santri', 3, 1], ['santri', 45, 2], ['kelas', 5, 1], ['kelas', 45, 2]]);

it('rapor: satu halaman per santri sampai 20 mapel', function (string $templat, int $mapel) {
    $k = kelasNilai(1);
    $data = app(DataRapor::class);
    $d = $data->snapshot($data->kelas($k['kelas'], Semester::Ganjil), $k['santri'][0]->id);
    $d['mapel'] = array_fill(0, $mapel, [...$d['mapel'][0], 'nilai' => 80, 'tuntas' => true, 'deskripsi' => 'Menguasai kompetensi dengan baik']);
    $r = ['data' => $d, 'draf' => false, 'nomor' => 'R/1', 'predikat_sikap' => null, 'sikap' => 'Santun', 'catatan' => 'Tingkatkan.'];
    $pdf = app(DokumenAkademik::class)->pdf("dokumen.{$templat}", [
        'rapor' => [$r, $r], 'pengaturan' => PengaturanRapor::untukUnit($k['unit']->id), 'tanggal' => '14 Desember 2026', 'kop' => DokumenAkademik::kop($k['unit']->id),
    ]);

    expect(halamanPdf($pdf))->toBe(2);
})->with(['rapor-diniyah', 'rapor-nasional'])->with([8, 20]);

it('legger: satu halaman untuk kelas kecil', function () {
    $k = kelasNilai(3);

    expect(halamanPdf(app(DokumenAkademik::class)->leggerPdf($k['kelas'], Semester::Ganjil)))->toBe(1);
});

it('legger dan leger CBT 14 mapel, 45 santri: menyambung tanpa halaman yatim', function (string $templat) {
    $k = kelasNilai(1);
    $kode = range(1, 14);
    $isi = $templat === 'legger'
        ? ['kelas' => $k['kelas'], 'rekap' => [...app(DataRapor::class)->kelas($k['kelas'], Semester::Ganjil),
            'mapel' => array_map(fn (int $i): array => ['kode' => "MP{$i}", 'nama' => "Mapel {$i}", 'kkm' => 75, 'mapel_kelas_id' => $i], $kode),
            'santri' => array_fill(0, 45, ['nis' => '1260001', 'nama' => 'Muhammad Abdurrahman Al-Fatih', 'nilai' => array_fill_keys($kode, ['nilai' => 70, 'tuntas' => false]),
                'jumlah' => 980, 'rata' => 70, 'peringkat' => 1, 'kehadiran' => ['sakit' => 0, 'izin' => 0, 'alpa' => 0]])]]
        : ['leger' => ['kelas' => $k['kelas'], 'konteks' => 'PAS Ganjil',
            'kolom' => array_map(fn (int $i): array => ['id' => $i, 'kode' => "MP{$i}", 'kkm' => 75, 'judul' => "Ujian {$i}"], $kode),
            'baris' => array_fill(0, 45, ['nis' => '1260001', 'nama' => 'Muhammad Abdurrahman Al-Fatih', 'nilai' => array_fill_keys($kode, 70.5), 'jumlah' => 987.0, 'rata' => 70.5])]];

    $pdf = app(DokumenAkademik::class)->pdf("dokumen.{$templat}", [...$isi, 'kop' => DokumenAkademik::kop($k['unit']->id), 'lanskap' => true], 'landscape');

    expect(halamanPdf($pdf))->toBeLessThanOrEqual(3)->toBeGreaterThan(1);
})->with(['legger', 'leger-cbt']);
