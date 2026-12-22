<?php

namespace App\Queries\Ujian;

use App\Models\UjianEvent;
use App\Models\UjianEventPeserta;
use App\Models\UjianTulisHasil;
use App\Models\UjianTulisJadwal;

/**
 * Leger nilai ujian tulis per rombel (Tahap 12C-2, D-156): baris peserta × kolom mapel, rata-rata, dan peringkat.
 * Sel kosong ditulis null; status kehadiran non-hadir ditampilkan sebagai singkatannya (I/S/A).
 */
final class LegerTulis
{
    /**
     * @return array{mapel: list<array{id: int, nama: string}>, baris: list<array{no: string, nama: string, nilai: array<int, float|string|null>, rata: float|null, peringkat: int|null}>}
     */
    public static function untuk(UjianEvent $event, int $kelasId): array
    {
        $jadwal = UjianTulisJadwal::query()->where('ujian_event_id', $event->id)
            ->whereHas('kelas', fn ($q) => $q->where('kelas_id', $kelasId))->with('mapel:id,nama')->orderBy('mulai')->get();
        $peserta = UjianEventPeserta::query()->where('ujian_event_id', $event->id)->where('kelas_id', $kelasId)->with('santri:id,nama')->orderBy('no_peserta')->get();
        $hasil = UjianTulisHasil::query()->whereIn('ujian_tulis_jadwal_id', $jadwal->modelKeys())->whereIn('ujian_event_peserta_id', $peserta->modelKeys())->get()
            ->keyBy(fn (UjianTulisHasil $h): string => $h->ujian_event_peserta_id.'|'.$h->ujian_tulis_jadwal_id);
        $singkat = ['izin' => 'I', 'sakit' => 'S', 'alpa' => 'A'];

        $baris = $peserta->map(function (UjianEventPeserta $p) use ($jadwal, $hasil, $singkat): array {
            $nilai = [];

            foreach ($jadwal as $j) {
                $h = $hasil[$p->id.'|'.$j->id] ?? null;
                $nilai[$j->mapel_id] = $h?->nilai !== null ? (float) $h->nilai : ($singkat[$h?->kehadiran?->value] ?? null);
            }

            $angka = array_filter($nilai, is_float(...));

            return ['no' => (string) $p->no_peserta, 'nama' => $p->santri->nama, 'nilai' => $nilai, 'rata' => $angka ? round(array_sum($angka) / count($angka), 2) : null, 'peringkat' => null];
        })->all();

        $urut = collect($baris)->filter(fn (array $b): bool => $b['rata'] !== null)->sortByDesc('rata')->keys()->values();

        foreach ($urut as $i => $k) {
            $baris[$k]['peringkat'] = $i > 0 && $baris[$urut[$i - 1]]['rata'] === $baris[$k]['rata'] ? $baris[$urut[$i - 1]]['peringkat'] : $i + 1;
        }

        return ['mapel' => $jadwal->map(fn (UjianTulisJadwal $j): array => ['id' => $j->mapel_id, 'nama' => $j->mapel->nama])->unique('id')->values()->all(), 'baris' => array_values($baris)];
    }
}
