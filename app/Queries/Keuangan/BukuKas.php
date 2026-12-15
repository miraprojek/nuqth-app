<?php

namespace App\Queries\Keuangan;

use App\Models\Akun;
use App\Models\Anggaran;

/**
 * Buku Kas Umum (BKU) & buku pembantu per akun, serta realisasi anggaran — semuanya dibaca dari jurnal (SPEC §6.11, §9).
 */
final class BukuKas
{
    /**
     * Mutasi satu akun dalam periode dengan saldo berjalan (BKU bila akun kas/bank, buku pembantu untuk akun lain).
     *
     * @return array{akun: string, saldo_awal: int, baris: list<array{tanggal: string, nomor: string, uraian: string, debit: int, kredit: int, saldo: int}>, saldo_akhir: int}
     */
    public static function mutasi(int $akunId, string $dari, string $sampai, ?int $unitId = null): array
    {
        $akun = Akun::query()->findOrFail($akunId);
        $tanda = $akun->normalDebit() ? 1 : -1;
        $saldo = $tanda * SaldoAkun::bersih($akunId, date('Y-m-d', strtotime($dari.' -1 day')), $unitId);
        $awal = $saldo;
        $baris = [];

        $rows = SaldoAkun::baris($dari, $sampai, $unitId)->where('jb.akun_id', $akunId)
            ->orderBy('j.tanggal')->orderBy('j.id')->orderBy('jb.id')
            ->get(['j.tanggal', 'j.nomor', 'j.keterangan', 'jb.debit', 'jb.kredit']);

        foreach ($rows as $r) {
            $saldo += $tanda * ((int) $r->debit - (int) $r->kredit);
            $baris[] = ['tanggal' => (string) $r->tanggal, 'nomor' => (string) $r->nomor, 'uraian' => (string) $r->keterangan,
                'debit' => (int) $r->debit, 'kredit' => (int) $r->kredit, 'saldo' => $saldo];
        }

        return ['akun' => $akun->kode.' '.$akun->nama, 'saldo_awal' => $awal, 'baris' => $baris, 'saldo_akhir' => $saldo];
    }

    /**
     * Anggaran vs realisasi per baris (realisasi = mutasi akun pada tahun anggaran, unit anggaran).
     *
     * @return list<array{uraian: string, akun: string, anggaran: int, realisasi: int, sisa: int, persen: int}>
     */
    public static function realisasiAnggaran(Anggaran $anggaran): array
    {
        $dari = $anggaran->tahun.'-01-01';
        $sampai = $anggaran->tahun.'-12-31';
        $dana = $anggaran->jenis === 'rkas_bos' ? 'dengan_pembatasan' : null;
        $hasil = [];

        foreach ($anggaran->baris()->with('akun')->get() as $b) {
            $tanda = $b->akun->normalDebit() ? 1 : -1;
            $real = $tanda * SaldoAkun::bersih($b->akun_id, $sampai, $anggaran->unit_id, $dana, $dari);
            $hasil[] = ['uraian' => $b->uraian, 'akun' => $b->akun->kode.' '.$b->akun->nama, 'anggaran' => $b->jumlah, 'realisasi' => $real,
                'sisa' => $b->jumlah - $real, 'persen' => $b->jumlah > 0 ? intdiv($real * 100, $b->jumlah) : 0];
        }

        return $hasil;
    }
}
