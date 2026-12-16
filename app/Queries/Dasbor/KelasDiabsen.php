<?php

namespace App\Queries\Dasbor;

use App\Enums\StatusSantri;
use App\Models\Kelas;
use App\Queries\HariEfektif;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Kelas yang wajib diabsen harian pada satu tanggal (tahun ajaran aktif, ada santri aktif, hari efektif unitnya)
 * beserta yang sudah/belum diabsen. Dipakai checker "Kelas belum diabsen" dan kartu "Kelas sudah diabsen" (SPEC §8.1).
 *
 * Membaca Kelas dengan global scope unit (jalankan di ActorContext/pengguna yang tepat).
 */
final class KelasDiabsen
{
    public function __construct(private readonly HariEfektif $hariEfektif) {}

    /**
     * @return array{wajib: Collection<int, Kelas>, sudah: Collection<int, Kelas>, belum: Collection<int, Kelas>}
     */
    public function pada(CarbonInterface $tanggal, ?int $waliPegawaiId = null): array
    {
        $tgl = $tanggal->toDateString();

        $kelas = Kelas::query()
            ->whereHas('tahunAjaran', fn ($q) => $q->where('is_aktif', true))
            ->whereHas('santri', fn ($q) => $q->where('status', StatusSantri::Aktif->value))
            ->when($waliPegawaiId !== null, fn ($q) => $q->where('wali_kelas_id', $waliPegawaiId))
            ->orderBy('nama')
            ->get(['id', 'unit_id', 'nama', 'tahun_ajaran_id', 'wali_kelas_id']);

        $efektif = [];
        $wajib = $kelas->filter(function (Kelas $k) use ($tanggal, &$efektif): bool {
            return $efektif[$k->unit_id] ??= $this->hariEfektif->isEfektif($tanggal, $k->unit_id);
        })->values();

        $sudahIds = DB::table('absensi_harian')->whereNull('deleted_at')->whereDate('tanggal', $tgl)
            ->whereIn('kelas_id', $wajib->pluck('id')->all())->distinct()->pluck('kelas_id')->map(fn ($id): int => (int) $id)->flip();

        return [
            'wajib' => $wajib,
            'sudah' => $wajib->filter(fn (Kelas $k): bool => isset($sudahIds[$k->id]))->values(),
            'belum' => $wajib->reject(fn (Kelas $k): bool => isset($sudahIds[$k->id]))->values(),
        ];
    }
}
