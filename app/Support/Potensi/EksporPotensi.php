<?php

namespace App\Support\Potensi;

use App\Models\PotensiGrouping;
use App\Models\PotensiHasil;
use App\Models\PotensiSesi;
use App\Models\Santri;
use App\Queries\Potensi\RekapPotensi;
use App\Support\Ekspor\SelAman;
use Illuminate\Support\Facades\File;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

/** Ekspor Excel/CSV rekap sesi dan kelompok; semua sel lewat `SelAman`. Mengembalikan path berkas sementara. */
final class EksporPotensi
{
    /** @param  list<int>  $kelasIds */
    public static function rekap(PotensiSesi $sesi, array $kelasIds, string $format): string
    {
        $dimensi = PembagiKelompok::dimensi($sesi);

        return self::tulis([
            ['NIS', 'Nama', 'L/P', 'Kelas', ...array_values($dimensi), 'Dominan', 'Profil', 'Gaya belajar', 'Catatan', 'Tanggal'],
            ...RekapPotensi::hasilSesi($sesi, $kelasIds)->map(fn (PotensiHasil $h): array => [
                $h->santri->nis, $h->santri->nama, $h->santri->jk->value, $h->kelas?->nama, ...array_map(fn (string $k): float => (float) ($h->persen[$k] ?? 0), array_keys($dimensi)),
                implode(', ', array_map(fn (string $k): string => $dimensi[$k] ?? $k, $h->dominan)), $h->label_profil, $h->gaya_belajar, implode(', ', $h->flag_kualitas), $h->dihitung_at->format('Y-m-d'),
            ])->all(),
        ], $format);
    }

    public static function kelompok(PotensiGrouping $g, string $format): string
    {
        $santri = self::anggota($g);
        $baris = [['Kelompok', 'No', 'NIS', 'Nama', 'L/P']];

        foreach ($g->hasil['kelompok'] as $k) {
            foreach ($k['anggota'] as $i => $id) {
                $baris[] = [$k['nama'], $i + 1, $santri[$id]->nis ?? '', $santri[$id]->nama ?? '', isset($santri[$id]) ? $santri[$id]->jk->value : ''];
            }
        }

        return self::tulis($baris, $format);
    }

    /** Ringkasan teks untuk disalin ke WhatsApp: nama saja, tanpa NIS dan tanpa skor. */
    public static function whatsapp(PotensiGrouping $g): string
    {
        $santri = self::anggota($g);
        $teks = "*{$g->nama}*\n{$g->kelas->nama} · {$g->sesi->nama}";

        foreach ($g->hasil['kelompok'] as $k) {
            $teks .= "\n\n*{$k['nama']}*";

            foreach ($k['anggota'] as $i => $id) {
                $teks .= "\n".($i + 1).'. '.($santri[$id]->nama ?? '–');
            }
        }

        return $teks;
    }

    /** @return array<int, Santri> */
    public static function anggota(PotensiGrouping $g): array
    {
        return Santri::query()->withoutGlobalScopes()->whereIn('id', [...array_merge([], ...array_column($g->hasil['kelompok'], 'anggota')), ...($g->hasil['tanpa_kelompok'] ?? [])])->get()->keyBy('id')->all();
    }

    /** @param  list<array<int, mixed>>  $baris */
    private static function tulis(array $baris, string $format): string
    {
        $path = storage_path('app/private/tmp/potensi-'.uniqid('', true).'.'.$format);
        File::ensureDirectoryExists(dirname($path));
        $writer = $format === 'csv' ? new CsvWriter : new XlsxWriter;
        $writer->openToFile($path);

        foreach ($baris as $b) {
            $writer->addRow(Row::fromValues(SelAman::baris($b)));
        }

        $writer->close();

        return $path;
    }
}
