<?php

namespace App\Queries;

use App\Enums\StatusKehadiran;
use App\Enums\StatusSantri;
use App\Models\Kelas;
use App\Models\Santri;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

/**
 * Laporan kehadiran harian per santri / per kelas dalam periode (SPEC §6.4).
 *
 * Hanya hari efektif yang dihitung (libur & bukan hari sekolah diabaikan walau ada data). Hari efektif
 * tanpa catatan dilaporkan sebagai "belum tercatat", tidak pernah dianggap alpa (D-036).
 * Persentase hadir = (hadir + dispensasi) / hari tercatat.
 */
final class RekapKehadiran
{
    public function __construct(private readonly HariEfektif $hariEfektif) {}

    /**
     * @return list<array{santri_id: int, nis: string, nama: string, hari_efektif: int, hadir: int, sakit: int, izin: int, alpa: int, dispensasi: int, tercatat: int, belum_tercatat: int, persen: float|null}>
     */
    public function perSantri(Kelas $kelas, DateTimeInterface $mulai, DateTimeInterface $selesai): array
    {
        [$mulai, $selesai] = $this->rentang($mulai, $selesai);
        $hari = $this->hariEfektif->daftar($mulai, $selesai, $kelas->unit_id);

        $hitung = $this->hitung([$kelas->id], $hari);

        $santriIds = Santri::query()->withoutGlobalScopes()->whereNull('deleted_at')
            ->where('kelas_id', $kelas->id)->where('status', StatusSantri::Aktif->value)->pluck('id')
            ->merge(array_keys($hitung[$kelas->id] ?? []))
            ->unique()->all();

        $santri = Santri::query()->withoutGlobalScopes()->whereIn('id', $santriIds)->orderBy('nama')->get(['id', 'nis', 'nama']);

        return $santri->map(fn (Santri $s): array => [
            'santri_id' => $s->id,
            'nis' => $s->nis,
            'nama' => $s->nama,
            ...$this->baris($hitung[$kelas->id][$s->id] ?? [], count($hari)),
        ])->values()->all();
    }

    /**
     * @param  list<int>  $kelasIds
     * @return list<array{kelas_id: int, kelas: string, unit: string, santri: int, hari_efektif: int, hadir: int, sakit: int, izin: int, alpa: int, dispensasi: int, tercatat: int, belum_tercatat: int, persen: float|null}>
     */
    public function perKelas(array $kelasIds, DateTimeInterface $mulai, DateTimeInterface $selesai): array
    {
        [$mulai, $selesai] = $this->rentang($mulai, $selesai);
        $kelas = Kelas::query()->withoutGlobalScopes()->with('unit')->whereIn('id', $kelasIds)
            ->orderBy('unit_id')->orderBy('tingkat')->orderBy('nama')->get();

        $jumlahSantri = Santri::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('status', StatusSantri::Aktif->value)
            ->whereIn('kelas_id', $kelasIds)->selectRaw('kelas_id, count(*) as n')->groupBy('kelas_id')->pluck('n', 'kelas_id');

        $hasil = [];

        foreach ($kelas->groupBy('unit_id') as $unitId => $daftar) {
            $hari = $this->hariEfektif->daftar($mulai, $selesai, (int) $unitId);
            $hitung = $this->hitung($daftar->pluck('id')->all(), $hari);

            foreach ($daftar as $k) {
                $n = (int) ($jumlahSantri[$k->id] ?? 0);
                $total = array_fill_keys(['hadir', 'sakit', 'izin', 'alpa', 'dispensasi'], 0);

                foreach ($hitung[$k->id] ?? [] as $perSantri) {
                    foreach ($perSantri as $status => $jumlah) {
                        $total[$status] += $jumlah;
                    }
                }

                $hasil[] = [
                    'kelas_id' => $k->id,
                    'kelas' => $k->nama,
                    'unit' => $k->unit->kode,
                    'santri' => $n,
                    ...$this->baris($total, count($hari) * $n),
                    'hari_efektif' => count($hari),
                ];
            }
        }

        return $hasil;
    }

    /**
     * Jumlah status per kelas per santri pada tanggal efektif.
     *
     * @param  list<int>  $kelasIds
     * @param  list<string>  $hari
     * @return array<int, array<int, array<string, int>>>
     */
    private function hitung(array $kelasIds, array $hari): array
    {
        if ($hari === [] || $kelasIds === []) {
            return [];
        }

        $rows = DB::table('absensi_harian')
            ->whereNull('deleted_at')
            ->whereIn('kelas_id', $kelasIds)
            ->whereIn('tanggal', $hari)
            ->selectRaw('kelas_id, santri_id, status, count(*) as n')
            ->groupBy('kelas_id', 'santri_id', 'status')
            ->get();

        $hasil = [];

        foreach ($rows as $r) {
            $hasil[(int) $r->kelas_id][(int) $r->santri_id][(string) $r->status] = (int) $r->n;
        }

        return $hasil;
    }

    /**
     * @param  array<string, int>  $jumlah
     * @return array{hari_efektif: int, hadir: int, sakit: int, izin: int, alpa: int, dispensasi: int, tercatat: int, belum_tercatat: int, persen: float|null}
     */
    private function baris(array $jumlah, int $hariEfektif): array
    {
        $nilai = [];

        foreach (StatusKehadiran::cases() as $status) {
            $nilai[$status->value] = (int) ($jumlah[$status->value] ?? 0);
        }

        $tercatat = array_sum($nilai);
        $hadir = $nilai['hadir'] + $nilai['dispensasi'];

        return [
            'hari_efektif' => $hariEfektif,
            ...$nilai,
            'tercatat' => $tercatat,
            'belum_tercatat' => max(0, $hariEfektif - $tercatat),
            'persen' => $tercatat === 0 ? null : round($hadir * 100 / $tercatat, 1),
        ];
    }

    /**
     * Hari setelah hari ini tidak dihitung (belum terjadi).
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function rentang(DateTimeInterface $mulai, DateTimeInterface $selesai): array
    {
        $selesai = CarbonImmutable::instance($selesai)->startOfDay();
        $hariIni = CarbonImmutable::today();

        return [CarbonImmutable::instance($mulai)->startOfDay(), $selesai->greaterThan($hariIni) ? $hariIni : $selesai];
    }
}
