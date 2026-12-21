<?php

namespace App\Queries\Cbt;

use App\Models\Ujian;
use App\Models\UjianPeserta;

/**
 * Rekap nilai satu jadwal CBT per rombel. Nilai null = belum selesai atau esainya menunggu koreksi.
 *
 * @phpstan-type BarisRekap array{santri_id: int, nomor: string, nis: string, nama: string, sesi: int, status: string, terjawab: int, soal: int, objektif: float|null, esai: float|null, nilai: float|null, menunggu: bool, pelanggaran: int}
 * @phpstan-type RombelRekap array{kelas_id: int, kelas: string, baris: list<BarisRekap>, dinilai: int, rata: float|null, tertinggi: float|null, terendah: float|null, tuntas: int}
 */
final class RekapNilaiCbt
{
    /** @return array{kkm: int, rombel: list<RombelRekap>} */
    public function untuk(Ujian $ujian, ?int $kelasId = null): array
    {
        $kkm = $ujian->mapel->kkm;
        $rombel = $ujian->peserta()->with(['santri', 'kelas', 'pesertaEvent'])->when($kelasId !== null, fn ($q) => $q->where('kelas_id', $kelasId))->get()
            ->sortBy('santri.nama')->groupBy('kelas_id')->sortBy(fn ($g) => $g->first()?->kelas->nama)
            ->map(function ($grup) use ($kkm): array {
                $nilai = $grup->whereNotNull('nilai')->map(fn (UjianPeserta $p): float => (float) $p->nilai);

                return [
                    'kelas_id' => $grup->firstOrFail()->kelas_id,
                    'kelas' => $grup->firstOrFail()->kelas->nama,
                    'baris' => array_values($grup->map(self::baris(...))->all()),
                    'dinilai' => $nilai->count(),
                    'rata' => $nilai->isEmpty() ? null : round((float) $nilai->avg(), 2),
                    'tertinggi' => $nilai->max(),
                    'terendah' => $nilai->min(),
                    'tuntas' => $nilai->filter(fn (float $n): bool => $n >= $kkm)->count(),
                ];
            });

        return ['kkm' => $kkm, 'rombel' => array_values($rombel->all())];
    }

    /** @return BarisRekap */
    private static function baris(UjianPeserta $p): array
    {
        return [
            'santri_id' => $p->santri_id,
            'nomor' => $p->pesertaEvent->no_peserta ?? '',
            'nis' => $p->santri->nis,
            'nama' => $p->santri->nama,
            'sesi' => $p->sesi_ke,
            'status' => $p->status->getLabel(),
            'terjawab' => $p->jumlah_terjawab,
            'soal' => count($p->urutan_soal_json ?? []),
            'objektif' => $p->nilai_objektif === null ? null : (float) $p->nilai_objektif,
            'esai' => $p->nilai_esai === null || $p->perlu_koreksi ? null : (float) $p->nilai_esai,
            'nilai' => $p->nilai === null ? null : (float) $p->nilai,
            'menunggu' => $p->perlu_koreksi,
            'pelanggaran' => $p->pelanggaran,
        ];
    }
}
