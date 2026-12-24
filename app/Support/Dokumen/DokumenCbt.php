<?php

namespace App\Support\Dokumen;

use App\Models\Kelas;
use App\Models\Ujian;
use App\Models\UjianPeserta;
use App\Queries\Cbt\LegerCbt;
use App\Queries\Cbt\RekapNilaiCbt;
use App\Support\Ekspor\SelAman;
use Illuminate\Support\Facades\File;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/** PDF & Excel hasil CBT (Tahap 12C-1): rekap nilai, leger rombel, dan bukti selesai peserta. Hanya membaca data. */
final class DokumenCbt
{
    public function __construct(
        private readonly DokumenAkademik $dokumen,
        private readonly RekapNilaiCbt $rekap,
        private readonly LegerCbt $leger,
    ) {}

    public function rekapPdf(Ujian $ujian, ?int $kelasId = null): string
    {
        $ujian->loadMissing(['mapel', 'event', 'unit']);

        return $this->dokumen->pdf('dokumen.rekap-cbt', ['ujian' => $ujian, 'rekap' => $this->rekap->untuk($ujian, $kelasId), 'kop' => DokumenAkademik::kop($ujian->unit_id)]);
    }

    public function rekapExcel(Ujian $ujian, ?int $kelasId = null): string
    {
        $rekap = $this->rekap->untuk($ujian, $kelasId);
        $baris = [
            ["Rekap nilai CBT: {$ujian->judul}"],
            ["{$ujian->mapel->nama} · KKM {$rekap['kkm']}"],
            ['Rombel', 'No. peserta', 'NIS', 'Nama', 'Sesi', 'Status', 'Terjawab', 'Jumlah soal', 'Skor objektif', 'Skor uraian', 'Nilai', 'Keterangan', 'Pelanggaran'],
        ];

        foreach ($rekap['rombel'] as $r) {
            foreach ($r['baris'] as $b) {
                $baris[] = [
                    $r['kelas'], $b['nomor'], $b['nis'], $b['nama'], $b['sesi'], $b['status'], $b['terjawab'], $b['soal'], $b['objektif'], $b['esai'], $b['nilai'],
                    $b['menunggu'] ? 'Menunggu koreksi' : ($b['nilai'] === null ? '' : ($b['nilai'] >= $rekap['kkm'] ? 'Tuntas' : 'Belum tuntas')), $b['pelanggaran'],
                ];
            }
        }

        return self::tulis($baris);
    }

    public function legerPdf(Ujian $ujian, Kelas $kelas): string
    {
        $kelas->loadMissing('unit');

        return $this->dokumen->pdf('dokumen.leger-cbt', ['leger' => $this->leger->untuk($ujian, $kelas), 'kop' => DokumenAkademik::kop($kelas->unit_id), 'lanskap' => true], 'landscape');
    }

    public function legerExcel(Ujian $ujian, Kelas $kelas): string
    {
        $leger = $this->leger->untuk($ujian, $kelas);
        $baris = [
            ["Leger CBT {$kelas->nama} · {$leger['konteks']}"],
            ['No', 'NIS', 'Nama', ...array_map(fn (array $k): string => "{$k['mapel']} (KKM {$k['kkm']})", $leger['kolom']), 'Jumlah', 'Rata-rata'],
        ];

        foreach ($leger['baris'] as $i => $b) {
            $baris[] = [$i + 1, $b['nis'], $b['nama'], ...array_values($b['nilai']), $b['jumlah'], $b['rata']];
        }

        return self::tulis($baris);
    }

    /** Bukti selesai untuk peserta; nilai hanya ikut bila sudah dipublikasikan dan final. */
    public function buktiSelesai(UjianPeserta $peserta): string
    {
        $peserta->loadMissing(['ujian.mapel', 'ujian.event', 'santri', 'kelas', 'ruang', 'pesertaEvent']);

        return $this->dokumen->pdf('dokumen.bukti-cbt', ['p' => $peserta, 'ujian' => $peserta->ujian, 'kop' => DokumenAkademik::kop($peserta->ujian->unit_id)]);
    }

    /** @param  list<array<int, mixed>>  $baris */
    private static function tulis(array $baris): string
    {
        $path = storage_path('app/private/tmp/cbt-'.uniqid('', true).'.xlsx');
        File::ensureDirectoryExists(dirname($path));
        $writer = new Writer;
        $writer->openToFile($path);

        foreach ($baris as $b) {
            $writer->addRow(Row::fromValues(SelAman::baris($b)));
        }

        $writer->close();

        return $path;
    }
}
