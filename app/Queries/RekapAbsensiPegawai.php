<?php

namespace App\Queries;

use App\Models\AbsensiPegawai;
use App\Models\JurnalMengajar;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

/**
 * Rekap absensi pegawai dalam periode + jumlah sesi mengajar berjurnal (bahan honor, Fase 7).
 */
final class RekapAbsensiPegawai
{
    /**
     * @param  list<int>  $pegawaiIds
     * @return array<int, array{hadir: int, sakit: int, izin: int, cuti: int, dinas_luar: int, alpa: int, jurnal: int}>
     */
    public function untuk(array $pegawaiIds, DateTimeInterface $mulai, DateTimeInterface $selesai): array
    {
        $kosong = ['hadir' => 0, 'sakit' => 0, 'izin' => 0, 'cuti' => 0, 'dinas_luar' => 0, 'alpa' => 0, 'jurnal' => 0];
        $hasil = array_fill_keys($pegawaiIds, $kosong);

        if ($pegawaiIds === []) {
            return [];
        }

        AbsensiPegawai::query()->withoutGlobalScopes()->whereNull('deleted_at')
            ->whereIn('pegawai_id', $pegawaiIds)
            ->whereBetween('tanggal', [$mulai->format('Y-m-d'), $selesai->format('Y-m-d')])
            ->select('pegawai_id', 'status', DB::raw('count(*) as n'))->groupBy('pegawai_id', 'status')
            ->get()
            ->each(function ($r) use (&$hasil): void {
                $hasil[(int) $r->pegawai_id][$r->status->value] = (int) $r->getAttribute('n');
            });

        JurnalMengajar::query()->withoutGlobalScopes()->whereNull('deleted_at')
            ->whereIn('pegawai_id', $pegawaiIds)
            ->whereBetween('tanggal', [$mulai->format('Y-m-d'), $selesai->format('Y-m-d')])
            ->select('pegawai_id', DB::raw('count(*) as n'))->groupBy('pegawai_id')
            ->pluck('n', 'pegawai_id')
            ->each(function ($n, $id) use (&$hasil): void {
                $hasil[(int) $id]['jurnal'] = (int) $n;
            });

        return $hasil;
    }
}
