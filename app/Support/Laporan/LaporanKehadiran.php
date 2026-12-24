<?php

namespace App\Support\Laporan;

use App\Models\Kelas;
use App\Queries\RekapKehadiran;
use App\Support\Dokumen\DokumenAkademik;
use Carbon\CarbonImmutable;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Data & berkas laporan kehadiran (layar, Excel, PDF) dari satu sumber: RekapKehadiran.
 * Kelas dibaca dengan global scope sehingga cakupan unit/kelas pengguna berlaku.
 */
final class LaporanKehadiran
{
    public function __construct(private readonly RekapKehadiran $rekap, private readonly DokumenAkademik $pdf) {}

    /**
     * @return array{mode: string, judul: string, periode: string, baris: list<array<string, mixed>>}
     */
    public function data(?int $kelasId, CarbonImmutable $dari, CarbonImmutable $sampai): array
    {
        $periode = $dari->translatedFormat('j M Y').' – '.$sampai->translatedFormat('j M Y');

        if ($kelasId !== null) {
            $kelas = Kelas::query()->findOrFail($kelasId);

            return ['mode' => 'santri', 'judul' => 'Kehadiran kelas '.$kelas->nama, 'periode' => $periode, 'baris' => $this->rekap->perSantri($kelas, $dari, $sampai)];
        }

        $ids = Kelas::query()->whereHas('tahunAjaran', fn ($q) => $q->where('is_aktif', true))->pluck('id')->all();

        return ['mode' => 'kelas', 'judul' => 'Kehadiran per kelas', 'periode' => $periode, 'baris' => $this->rekap->perKelas($ids, $dari, $sampai)];
    }

    /** @return list<array{0: string, 1: string}> kunci => judul kolom */
    public static function kolom(string $mode): array
    {
        $awal = $mode === 'santri' ? [['nis', 'NIS'], ['nama', istilah('santri')]] : [['unit', 'Unit'], ['kelas', 'Kelas'], ['santri', istilah('santri')]];

        return [...$awal, ['hari_efektif', 'Hari efektif'], ['hadir', 'Hadir'], ['sakit', 'Sakit'], ['izin', 'Izin'], ['alpa', 'Alpa'],
            ['dispensasi', 'Dispensasi'], ['belum_tercatat', 'Belum tercatat'], ['persen', '% Hadir']];
    }

    /** @param array{mode: string, judul: string, periode: string, baris: list<array<string, mixed>>} $data */
    public function xlsx(array $data): string
    {
        $berkas = tempnam(sys_get_temp_dir(), 'nqk');
        $writer = new Writer;
        $writer->openToFile($berkas);
        $tebal = (new Style)->withFontBold(true);
        $kolom = self::kolom($data['mode']);

        $writer->addRow(Row::fromValuesWithStyle([$data['judul'].' · '.$data['periode']], $tebal));
        $writer->addRow(Row::fromValues(['Hari tanpa catatan dihitung "belum tercatat", bukan alpa. Libur & bukan hari sekolah tidak dihitung.']));
        $writer->addRow(Row::fromValuesWithStyle(array_column($kolom, 1), $tebal));

        foreach ($data['baris'] as $b) {
            $writer->addRow(Row::fromValues(array_map(fn (array $k): mixed => $b[$k[0]] ?? null, $kolom)));
        }

        $writer->close();
        $isi = (string) file_get_contents($berkas);
        @unlink($berkas);

        return $isi;
    }

    /** @param array{mode: string, judul: string, periode: string, baris: list<array<string, mixed>>} $data */
    public function pdf(array $data): string
    {
        $lanskap = $data['mode'] !== 'santri';

        return $this->pdf->pdf('dokumen.laporan-kehadiran', [
            'data' => $data,
            'kolom' => self::kolom($data['mode']),
            'kop' => DokumenAkademik::kop(null),
            'lanskap' => $lanskap,
        ], $lanskap ? 'landscape' : 'portrait');
    }
}
