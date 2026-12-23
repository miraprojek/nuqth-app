<?php

namespace App\Support\Keuangan;

use App\Accounting\Rupiah;
use App\Models\Donasi;
use App\Models\GajiSlip;
use App\Models\Pembayaran;
use App\Queries\Keuangan\FilterLaporan;
use App\Queries\Keuangan\LaporanKeuangan;
use App\Queries\Keuangan\UmurPiutang;
use Barryvdh\DomPDF\Facade\Pdf;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Dokumen keuangan (Fase 6): laporan ISAK 35 (layar, PDF, Excel) dan kwitansi pembayaran (PDF).
 * Hanya baca; jejak unduhan dicatat lewat CatatUnduhKeuangan oleh controller.
 */
final class DokumenKeuangan
{
    /** kunci → judul laporan */
    public const LAPORAN = [
        'posisi' => 'Laporan Posisi Keuangan',
        'penghasilan' => 'Laporan Penghasilan Komprehensif',
        'aset_neto' => 'Laporan Perubahan Aset Neto',
        'arus_kas' => 'Laporan Arus Kas',
        'calk' => 'Catatan atas Laporan Keuangan',
        'neraca_saldo' => 'Neraca Saldo',
        'piutang' => 'Laporan Piutang & Umur Piutang',
        'pembatalan' => 'Riwayat Pembatalan',
    ];

    /** @return array<string, mixed> */
    public function data(string $jenis, FilterLaporan $f): array
    {
        $lap = LaporanKeuangan::untuk($f);

        return match ($jenis) {
            'posisi' => $lap->posisiKeuangan(),
            'penghasilan' => $lap->penghasilanKomprehensif(),
            'aset_neto' => $lap->perubahanAsetNeto(),
            'arus_kas' => $lap->arusKas(),
            'calk' => $lap->calk(),
            'neraca_saldo' => $lap->neracaSaldo(),
            'piutang' => UmurPiutang::hitung($f->sampai, $f->unitId, $f->dana?->value),
            'pembatalan' => ['baris' => $lap->riwayatPembatalan()],
            default => throw new \InvalidArgumentException("Laporan {$jenis} tidak dikenal."),
        };
    }

    public function pdf(string $jenis, FilterLaporan $f): string
    {
        return Pdf::loadView('dokumen.laporan-keuangan', [
            'jenis' => $jenis,
            'judul' => self::LAPORAN[$jenis],
            'filter' => $f,
            'd' => $this->data($jenis, $f),
            'pondok' => ['nama' => (string) pengaturan('pondok.nama', 'Pondok Pesantren')],
        ])->setPaper('a4', $jenis === 'neraca_saldo' || $jenis === 'pembatalan' ? 'landscape' : 'portrait')->output();
    }

    public function xlsx(string $jenis, FilterLaporan $f): string
    {
        $berkas = (string) tempnam(sys_get_temp_dir(), 'nqku');
        $writer = new Writer;
        $writer->openToFile($berkas);
        $tebal = (new Style)->withFontBold(true);

        $writer->addRow(Row::fromValuesWithStyle([self::LAPORAN[$jenis]], $tebal));
        $writer->addRow(Row::fromValues([$f->label()]));
        $writer->addRow(Row::fromValues(['Nilai dalam rupiah penuh (bilangan bulat).']));
        $writer->addRow(Row::fromValues([]));

        foreach ($this->baris($jenis, $this->data($jenis, $f)) as [$nilai, $gaya]) {
            $writer->addRow($gaya ? Row::fromValuesWithStyle($nilai, $tebal) : Row::fromValues($nilai));
        }

        $writer->close();
        $isi = (string) file_get_contents($berkas);
        @unlink($berkas);

        return $isi;
    }

    /**
     * Laporan diratakan menjadi baris lembar kerja: [nilai[], tebal?]. Nominal tetap angka (bukan teks).
     *
     * @param  array<string, mixed>  $d
     * @return list<array{0: list<string|int|null>, 1: bool}>
     */
    public function baris(string $jenis, array $d): array
    {
        $r = [];
        $tambah = function (array $nilai, bool $tebal = false) use (&$r): void {
            $r[] = [array_values($nilai), $tebal];
        };

        switch ($jenis) {
            case 'posisi':
                foreach (['aset' => 'ASET', 'liabilitas' => 'LIABILITAS'] as $k => $judul) {
                    $tambah([$judul], true);

                    foreach ($d[$k]['kelompok'] as $g) {
                        $tambah([$g['nama']], true);

                        foreach ($g['akun'] as $a) {
                            $tambah(['  '.$a['kode'].' '.$a['nama'], $a['saldo']]);
                        }

                        $tambah(['Jumlah '.$g['nama'], $g['total']], true);
                    }

                    $tambah(['TOTAL '.$judul, $d[$k]['total']], true);
                }

                $tambah(['ASET NETO'], true);
                $tambah(['  Tanpa pembatasan dari pemberi sumber daya', $d['aset_neto']['tanpa']]);
                $tambah(['  Dengan pembatasan dari pemberi sumber daya', $d['aset_neto']['dengan']]);
                $tambah(['TOTAL ASET NETO', $d['aset_neto']['total']], true);
                $tambah(['TOTAL LIABILITAS DAN ASET NETO', $d['total_liabilitas_aset_neto']], true);
                break;

            case 'penghasilan':
                foreach ($d['dana'] as $x) {
                    $tambah([mb_strtoupper($x['label'])], true);
                    $tambah(['Pendapatan'], true);

                    foreach ($x['pendapatan'] as $a) {
                        $tambah(['  '.$a['kode'].' '.$a['nama'], $a['nilai']]);
                    }

                    $tambah(['Jumlah pendapatan', $x['total_pendapatan']], true);
                    $tambah(['Beban'], true);

                    foreach ($x['beban'] as $a) {
                        $tambah(['  '.$a['kode'].' '.$a['nama'], $a['nilai']]);
                    }

                    $tambah(['Jumlah beban', $x['total_beban']], true);
                    $tambah(['Surplus (defisit)', $x['surplus']], true);
                }

                $tambah(['TOTAL PENGHASILAN KOMPREHENSIF', $d['surplus']], true);
                break;

            case 'aset_neto':
                $tambah(['Dana', 'Saldo awal', 'Surplus (defisit)', 'Penyesuaian', 'Saldo akhir'], true);

                foreach ($d['dana'] as $x) {
                    $tambah([$x['label'], $x['awal'], $x['surplus'], $x['penyesuaian'], $x['akhir']]);
                }

                $tambah(['Total', $d['awal'], $d['surplus'], $d['penyesuaian'], $d['akhir']], true);
                break;

            case 'arus_kas':
                foreach ($d['kelompok'] as $g) {
                    $tambah([$g['label']], true);

                    foreach ($g['baris'] as $b) {
                        $tambah(['  '.$b['nama'], $b['nilai']]);
                    }

                    $tambah(['Arus kas bersih '.mb_strtolower($g['label']), $g['total']], true);
                }

                $tambah(['Kenaikan (penurunan) kas', $d['kenaikan']], true);
                $tambah(['Kas & setara kas awal periode', $d['kas_awal']]);
                $tambah(['Kas & setara kas akhir periode', $d['kas_akhir']], true);
                break;

            case 'neraca_saldo':
                $tambah(['Kode', 'Akun', 'Mutasi debit', 'Mutasi kredit', 'Saldo debit', 'Saldo kredit'], true);

                foreach ($d['baris'] as $b) {
                    $tambah([$b['kode'], $b['nama'], $b['debit'], $b['kredit'], $b['saldo_debit'], $b['saldo_kredit']]);
                }

                $tambah(['', 'Total', $d['total_debit'], $d['total_kredit'], $d['total_saldo_debit'], $d['total_saldo_kredit']], true);
                break;

            case 'calk':
                $tambah(['1. Kas dan setara kas'], true);

                foreach ($d['kas_bank'] as $a) {
                    $tambah(['  '.$a['kode'].' '.$a['nama'], $a['saldo']]);
                }

                $tambah(['2. Piutang '.mb_strtolower(istilah('santri')), $d['piutang_buku']], true);

                foreach (UmurPiutang::KELOMPOK as $k => $label) {
                    $tambah(['  '.$label, $d['umur_piutang'][$k] ?? 0]);
                }

                $tambah(['3. Pendapatan'], true);

                foreach ($d['pendapatan'] as $a) {
                    $tambah(['  '.$a['kode'].' '.$a['nama'], $a['nilai']]);
                }

                $tambah(['4. Aset neto'], true);
                $tambah(['  Tanpa pembatasan', $d['aset_neto']['tanpa']]);
                $tambah(['  Dengan pembatasan', $d['aset_neto']['dengan']]);
                $tambah(['5. Jumlah jurnal periode', $d['jumlah_jurnal']]);
                $tambah(['   Di antaranya dibatalkan (void)', $d['jumlah_void']]);
                break;

            case 'piutang':
                $tambah(['Umur piutang', 'Nilai'], true);

                foreach (UmurPiutang::KELOMPOK as $k => $label) {
                    $tambah([$label, $d['kelompok'][$k] ?? 0]);
                }

                $tambah(['Total', $d['total']], true);
                $tambah([]);
                $tambah([istilah('santri'), 'Unit', 'Sisa tagihan', 'Telat terlama (hari)'], true);

                foreach ($d['santri'] as $s) {
                    $tambah([$s['nama'], $s['unit'], $s['total'], $s['terlama']]);
                }

                break;

            case 'pembatalan':
                $tambah(['Tanggal', 'Jurnal pembalik', 'Jurnal asal', 'Keterangan', 'Nominal', 'Diajukan', 'Disetujui'], true);

                foreach ($d['baris'] as $b) {
                    $tambah([$b['tanggal'], $b['nomor'], $b['asal'], $b['keterangan'], $b['nominal'], $b['diajukan'], $b['disetujui']]);
                }

                break;
        }

        return $r;
    }

    public function slipGaji(GajiSlip $s): string
    {
        $s->loadMissing(['periode', 'pegawai.unit', 'item']);

        return Pdf::loadView('dokumen.slip-gaji', ['s' => $s, 'terbilang' => Rupiah::terbilang($s->neto), 'pondok' => $this->pondok()])
            ->setPaper([0, 0, 595.28, 420.94])->output();
    }

    public function kwitansiDonasi(Donasi $d): string
    {
        $d->loadMissing(['kampanye', 'akunKas']);

        return Pdf::loadView('dokumen.kwitansi-donasi', ['d' => $d, 'terbilang' => Rupiah::terbilang($d->jumlah), 'pondok' => $this->pondok()])
            ->setPaper([0, 0, 595.28, 420.94])->output();
    }

    /** @return array{nama: string, alamat: string, kota: string, telepon: string} */
    private function pondok(): array
    {
        return [
            'nama' => (string) pengaturan('pondok.nama', 'Pondok Pesantren'),
            'alamat' => (string) pengaturan('pondok.alamat', ''),
            'kota' => (string) pengaturan('pondok.kota_ttd', ''),
            'telepon' => (string) pengaturan('pondok.telepon', ''),
        ];
    }

    public function kwitansi(Pembayaran $p): string
    {
        $p->loadMissing(['santri.kelas', 'alokasi.tagihan.jenis', 'akunKas', 'penerima']);

        return Pdf::loadView('dokumen.kwitansi', [
            'p' => $p,
            'terbilang' => Rupiah::terbilang($p->jumlah_diterima),
            'pondok' => [
                'nama' => (string) pengaturan('pondok.nama', 'Pondok Pesantren'),
                'alamat' => (string) pengaturan('pondok.alamat', ''),
                'kota' => (string) pengaturan('pondok.kota_ttd', ''),
                'telepon' => (string) pengaturan('pondok.telepon', ''),
            ],
        ])->setPaper([0, 0, 595.28, 420.94])->output(); // A5 lanskap
    }
}
