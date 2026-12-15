<?php

namespace App\Queries;

use App\Enums\StatusKehadiran;
use App\Models\Santri;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

/**
 * Rekap Bolos (SPEC §6.4 "deteksi pola alpa") dalam 30 hari terakhir, ambang dari pengaturan:
 * - alpa harian ≥ `absensi.ambang_alpa_30_hari`;
 * - alpa beruntun (hari efektif berurutan) ≥ `absensi.ambang_alpa_beruntun`;
 * - bolos jam pelajaran: hadir di absen harian tetapi alpa di absen sesi ≥ `absensi.ambang_bolos_sesi` kali.
 */
final class PolaBolos
{
    public const JENDELA_HARI = 30;

    public function __construct(private readonly HariEfektif $hariEfektif) {}

    /**
     * @param  list<int>  $kelasIds
     * @return list<array{santri_id: int, nis: string, nama: string, kelas_id: int, kelas: string, unit_id: int, alpa: int, alpa_beruntun: int, bolos_sesi: int, alasan: list<string>}>
     */
    public function deteksi(array $kelasIds, ?DateTimeInterface $akhir = null): array
    {
        if ($kelasIds === []) {
            return [];
        }

        $akhir = CarbonImmutable::instance($akhir ?? now())->startOfDay();
        $awal = $akhir->subDays(self::JENDELA_HARI - 1);

        $ambangAlpa = (int) pengaturan('absensi.ambang_alpa_30_hari', 3);
        $ambangBeruntun = (int) pengaturan('absensi.ambang_alpa_beruntun', 2);
        $ambangSesi = (int) pengaturan('absensi.ambang_bolos_sesi', 3);

        $alpa = DB::table('absensi_harian')->whereNull('deleted_at')
            ->whereIn('kelas_id', $kelasIds)
            ->whereBetween('tanggal', [$awal->toDateString(), $akhir->toDateString()])
            ->where('status', StatusKehadiran::Alpa->value)
            ->get(['santri_id', 'unit_id', 'tanggal']);

        $sesi = DB::table('absensi_sesi as s')
            ->join('absensi_harian as h', fn ($j) => $j->on('h.santri_id', '=', 's.santri_id')->on('h.tanggal', '=', 's.tanggal'))
            ->whereNull('s.deleted_at')->whereNull('h.deleted_at')
            ->whereIn('s.kelas_id', $kelasIds)
            ->whereBetween('s.tanggal', [$awal->toDateString(), $akhir->toDateString()])
            ->where('s.status', StatusKehadiran::Alpa->value)
            ->where('h.status', StatusKehadiran::Hadir->value)
            ->selectRaw('s.santri_id, count(*) as n')
            ->groupBy('s.santri_id')
            ->pluck('n', 's.santri_id');

        $efektifPerUnit = [];
        $perSantri = [];

        foreach ($alpa as $row) {
            $unit = (int) $row->unit_id;
            $efektifPerUnit[$unit] ??= array_flip($this->hariEfektif->daftar($awal, $akhir, $unit));
            $tgl = substr((string) $row->tanggal, 0, 10);

            if (isset($efektifPerUnit[$unit][$tgl])) {
                $perSantri[(int) $row->santri_id][] = $efektifPerUnit[$unit][$tgl]; // indeks urutan hari efektif
            }
        }

        $hasil = [];
        $kandidat = array_unique([...array_keys($perSantri), ...array_map('intval', $sesi->keys()->all())]);

        if ($kandidat === []) {
            return [];
        }

        $santri = Santri::query()->withoutGlobalScopes()->with(['kelas' => fn ($q) => $q->withoutGlobalScopes()])
            ->whereIn('id', $kandidat)->get()->keyBy('id');

        foreach ($kandidat as $id) {
            $urutan = $perSantri[$id] ?? [];
            sort($urutan);
            $jumlahAlpa = count($urutan);
            $beruntun = $this->beruntunTerpanjang($urutan);
            $bolosSesi = (int) ($sesi[$id] ?? 0);
            $alasan = [];

            if ($jumlahAlpa >= $ambangAlpa) {
                $alasan[] = "Alpa {$jumlahAlpa} hari dalam ".self::JENDELA_HARI.' hari';
            }

            if ($beruntun >= $ambangBeruntun) {
                $alasan[] = "Alpa {$beruntun} hari berturut-turut";
            }

            if ($bolosSesi >= $ambangSesi) {
                $alasan[] = "Hadir harian tetapi alpa di {$bolosSesi} jam pelajaran";
            }

            $s = $santri->get($id);

            if ($alasan === [] || $s === null) {
                continue;
            }

            $hasil[] = [
                'santri_id' => $s->id,
                'nis' => $s->nis,
                'nama' => $s->nama,
                'kelas_id' => (int) $s->kelas_id,
                'kelas' => $s->kelas->nama ?? '—',
                'unit_id' => $s->unit_id,
                'alpa' => $jumlahAlpa,
                'alpa_beruntun' => $beruntun,
                'bolos_sesi' => $bolosSesi,
                'alasan' => $alasan,
            ];
        }

        usort($hasil, fn (array $a, array $b): int => [$b['alpa'], $b['bolos_sesi'], $a['nama']] <=> [$a['alpa'], $a['bolos_sesi'], $b['nama']]);

        return $hasil;
    }

    /**
     * @param  list<int>  $urutan  indeks hari efektif yang alpa (terurut)
     */
    private function beruntunTerpanjang(array $urutan): int
    {
        $terpanjang = 0;
        $sekarang = 0;
        $sebelum = null;

        foreach ($urutan as $i) {
            $sekarang = $sebelum !== null && $i === $sebelum + 1 ? $sekarang + 1 : 1;
            $terpanjang = max($terpanjang, $sekarang);
            $sebelum = $i;
        }

        return $terpanjang;
    }
}
