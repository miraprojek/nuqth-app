<?php

namespace App\Queries;

use App\Enums\JenisKalender;
use App\Enums\StatusSantri;
use App\Models\KalenderEvent;
use App\Models\KedatanganSantri;
use App\Models\Santri;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Kedatangan santri setelah libur (SPEC §6.4, D-046). "Libur pulang" = agenda `libur` minimal
 * MIN_HARI hari. Masa kedatangan: 3 hari sebelum hari terakhir libur s.d. 14 hari sesudahnya.
 * Terlambat = datang setelah hari terakhir libur pukul `absensi.jam_batas_kedatangan`.
 */
final class KedatanganLibur
{
    public const MIN_HARI = 3;

    /** Libur pulang yang sedang dalam masa kedatangan untuk unit ini (global atau unit). */
    public function liburAktif(?int $unitId, ?CarbonImmutable $saat = null): ?KalenderEvent
    {
        $saat ??= CarbonImmutable::now();

        return $this->liburPulang($unitId)
            ->whereDate('tanggal_selesai', '>=', $saat->subDays(14)->toDateString())
            ->whereDate('tanggal_selesai', '<=', $saat->addDays(3)->toDateString())
            ->orderByDesc('tanggal_selesai')
            ->first();
    }

    /**
     * Libur pulang dalam 120 hari terakhir (untuk pilihan di halaman), terbaru dulu.
     *
     * @return Collection<int, KalenderEvent>
     */
    public function daftar(?int $unitId): Collection
    {
        return $this->liburPulang($unitId)
            ->whereDate('tanggal_selesai', '>=', CarbonImmutable::today()->subDays(120)->toDateString())
            ->whereDate('tanggal_mulai', '<=', CarbonImmutable::today()->addDays(3)->toDateString())
            ->orderByDesc('tanggal_selesai')
            ->get();
    }

    public function batas(KalenderEvent $libur): CarbonImmutable
    {
        $jam = (string) pengaturan('absensi.jam_batas_kedatangan', '17:00');
        $jam = preg_match('/^\d{2}:\d{2}$/', $jam) === 1 ? $jam : '17:00';

        return CarbonImmutable::parse($libur->tanggal_selesai->toDateString().' '.$jam);
    }

    public function terlambat(KalenderEvent $libur, CarbonImmutable $waktu): bool
    {
        return $waktu->greaterThan($this->batas($libur));
    }

    /**
     * Rekap per santri aktif: datang tepat, terlambat, atau belum.
     *
     * @return array{datang: int, terlambat: int, belum: int, baris: list<array{santri: Santri, kedatangan: KedatanganSantri|null}>}
     */
    public function rekap(KalenderEvent $libur, ?int $unitId = null, ?int $kelasId = null): array
    {
        $santri = Santri::query()->where('status', StatusSantri::Aktif->value)
            ->when($libur->unit_id !== null, fn ($q) => $q->where('unit_id', $libur->unit_id))
            ->when($unitId !== null, fn ($q) => $q->where('unit_id', $unitId))
            ->when($kelasId !== null, fn ($q) => $q->where('kelas_id', $kelasId))
            ->with('kelas')
            ->orderBy('nama')
            ->get(['id', 'nama', 'nis', 'unit_id', 'kelas_id']);

        $datang = KedatanganSantri::query()->withoutGlobalScopes()->whereNull('deleted_at')
            ->where('kalender_event_id', $libur->id)->whereIn('santri_id', $santri->modelKeys())
            ->get()->keyBy('santri_id');

        $baris = [];
        $hitung = ['datang' => 0, 'terlambat' => 0, 'belum' => 0];

        foreach ($santri as $s) {
            $k = $datang->get($s->id);
            $hitung[$k === null ? 'belum' : ($k->terlambat ? 'terlambat' : 'datang')]++;
            $baris[] = ['santri' => $s, 'kedatangan' => $k];
        }

        return [...$hitung, 'baris' => $baris];
    }

    /** @return Builder<KalenderEvent> */
    private function liburPulang(?int $unitId)
    {
        return KalenderEvent::query()->withoutGlobalScope('unit')
            ->where('jenis', JenisKalender::Libur->value)
            ->where(fn ($q) => $q->whereNull('unit_id')->when($unitId !== null, fn ($q) => $q->orWhere('unit_id', $unitId)))
            ->whereRaw('DATEDIFF(tanggal_selesai, tanggal_mulai) >= ?', [self::MIN_HARI - 1]);
    }
}
