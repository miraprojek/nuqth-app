<?php

namespace App\Queries;

use App\Models\AbsensiSesi;
use App\Models\Jadwal;
use App\Models\JurnalMengajar;
use App\Models\PenugasanPengganti;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Kelas kosong (SPEC §6.4): sesi terjadwal yang jam mulainya sudah lewat tetapi belum punya
 * absen sesi maupun jurnal mengajar. Hari tidak efektif tidak pernah punya kelas kosong.
 * Mengikuti cakupan unit pengguna (global scope Jadwal/Kelas).
 */
final class KelasKosong
{
    public const KOSONG = 'kosong';

    public const TERISI = 'terisi';

    public const BELUM_MULAI = 'belum_mulai';

    public function __construct(private readonly HariEfektif $hariEfektif) {}

    /**
     * @return Collection<int, array{jadwal: Jadwal, pengganti: PenugasanPengganti|null}>
     */
    public function pada(CarbonInterface $tanggal, ?int $unitId = null, ?CarbonInterface $sekarang = null): Collection
    {
        return $this->sesiPada($tanggal, $unitId, $sekarang)
            ->filter(fn (array $s): bool => $s['status'] === self::KOSONG)
            ->values()
            ->map(fn (array $s): array => ['jadwal' => $s['jadwal'], 'pengganti' => $s['pengganti']]);
    }

    /**
     * Semua sesi terjadwal pada tanggal itu beserta statusnya (kosong / terisi / belum mulai).
     * Hari tidak efektif → koleksi kosong.
     *
     * @return Collection<int, array{jadwal: Jadwal, pengganti: PenugasanPengganti|null, status: string}>
     */
    public function sesiPada(CarbonInterface $tanggal, ?int $unitId = null, ?CarbonInterface $sekarang = null): Collection
    {
        $sekarang = CarbonImmutable::instance($sekarang ?? now());
        $tanggal = CarbonImmutable::instance($tanggal)->startOfDay();
        $tgl = $tanggal->toDateString();
        $batasJam = match (true) {
            $tanggal->greaterThan($sekarang->startOfDay()) => '',
            $tanggal->isSameDay($sekarang) => $sekarang->format('H:i:s'),
            default => '23:59:59',
        };

        $jadwal = Jadwal::query()
            ->with(['kelas.unit', 'mapelKelas.mapel', 'mapelKelas.pengampu.user', 'jamPelajaran'])
            ->where('hari', $tanggal->isoWeekday())
            ->whereHas('kelas', fn ($k) => $k->when($unitId !== null, fn ($q) => $q->where('unit_id', $unitId))
                ->whereHas('tahunAjaran', fn ($t) => $t->where('is_aktif', true)))
            ->get();

        $ids = $jadwal->pluck('id');
        $terisi = AbsensiSesi::query()->withoutGlobalScopes()->whereNull('deleted_at')->whereDate('tanggal', $tgl)->whereIn('jadwal_id', $ids)->distinct()->pluck('jadwal_id')
            ->merge(JurnalMengajar::query()->withoutGlobalScopes()->whereNull('deleted_at')->whereDate('tanggal', $tgl)->whereIn('jadwal_id', $ids)->pluck('jadwal_id'))
            ->flip();

        $penugasan = PenugasanPengganti::query()->withoutGlobalScopes()->with('pengganti.user')
            ->whereNull('deleted_at')->whereDate('tanggal', $tgl)->whereIn('jadwal_id', $ids)->get()->keyBy('jadwal_id');

        $efektif = [];

        return $jadwal
            ->filter(function (Jadwal $j) use ($tanggal, &$efektif): bool {
                return $efektif[$j->kelas->unit_id] ??= $this->hariEfektif->isEfektif($tanggal, $j->kelas->unit_id);
            })
            ->sortBy(fn (Jadwal $j): string => $j->jamPelajaran->mulai.'|'.$j->kelas->nama)
            ->values()
            ->map(fn (Jadwal $j): array => [
                'jadwal' => $j,
                'pengganti' => $penugasan->get($j->id),
                'status' => match (true) {
                    $terisi->has($j->id) => self::TERISI,
                    $batasJam !== '' && $j->jamPelajaran->mulai <= $batasJam => self::KOSONG,
                    default => self::BELUM_MULAI,
                },
            ]);
    }
}
