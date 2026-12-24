<?php

namespace App\Support\Organisasi;

use App\Models\MasaKhidmat;
use App\Queries\Organisasi\SusunanPengurus;
use App\Support\Ekspor\SelAman;
use Illuminate\Support\Facades\File;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/** Excel susunan pengurus, tanpa NIK, NIY, atau kontak; semua sel lewat `SelAman` (D-221). */
final class EksporPengurus
{
    /** Path berkas sementara. */
    public static function buat(MasaKhidmat $masa): string
    {
        $path = storage_path('app/private/tmp/pengurus-'.uniqid('', true).'.xlsx');
        File::ensureDirectoryExists(dirname($path));
        $w = new Writer;
        $w->openToFile($path);
        $tulis = fn (array $baris) => $w->addRow(Row::fromValues(SelAman::baris($baris)));

        $tulis(["Susunan Pengurus {$masa->penerbit()}"]);
        $tulis(["Masa khidmat {$masa->nama} ({$masa->rentang()})"]);
        $tulis(['No', 'Divisi/Unsur', 'Jabatan', 'Cakupan', 'Nama Lengkap', 'Keterangan', 'Nomor SK']);

        foreach (app(SusunanPengurus::class)->untuk($masa) as $b) {
            $tulis([$b['no'], $b['divisi'], $b['jabatan'], $b['cakupan'], $b['nama'], $b['keterangan'], $b['nomor_sk']]);
        }

        $w->close();

        return $path;
    }
}
