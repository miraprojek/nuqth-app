<?php

namespace App\Queries;

use App\Enums\JenisKalender;
use App\Models\KalenderEvent;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Pertanyaan baca atas kalender akademik (SPEC §6.1): dipakai absensi (hari libur
 * tidak dihitung alpa) dan bel. Agenda tanpa unit berlaku untuk semua unit.
 */
final class KalenderAkademik
{
    /**
     * Hari Jumat dan Ahad tidak dianggap libur bawaan; pondok menandai libur lewat agenda `libur`.
     * Agenda `efektif_khusus` membatalkan libur pada tanggal itu.
     */
    public function isLibur(DateTimeInterface $tanggal, ?int $unitId = null): bool
    {
        $agenda = $this->agendaPada($tanggal, $unitId);

        if ($agenda->contains(fn (KalenderEvent $e): bool => $e->jenis === JenisKalender::EfektifKhusus)) {
            return false;
        }

        return $agenda->contains(fn (KalenderEvent $e): bool => $e->jenis === JenisKalender::Libur);
    }

    /**
     * Jumlah hari efektif (tidak libur) dalam rentang, inklusif.
     */
    public function jumlahHariEfektif(DateTimeInterface $mulai, DateTimeInterface $selesai, ?int $unitId = null): int
    {
        $agenda = $this->query($unitId)
            ->whereDate('tanggal_mulai', '<=', $selesai)
            ->whereDate('tanggal_selesai', '>=', $mulai)
            ->get();

        $jumlah = 0;

        foreach (CarbonPeriod::create($mulai, $selesai) as $hari) {
            $pada = $agenda->filter(fn (KalenderEvent $e): bool => $hari->between($e->tanggal_mulai->startOfDay(), $e->tanggal_selesai->endOfDay()));
            $efektifKhusus = $pada->contains(fn (KalenderEvent $e): bool => $e->jenis === JenisKalender::EfektifKhusus);
            $libur = $pada->contains(fn (KalenderEvent $e): bool => $e->jenis === JenisKalender::Libur);

            if ($efektifKhusus || ! $libur) {
                $jumlah++;
            }
        }

        return $jumlah;
    }

    /**
     * @return Collection<int, KalenderEvent>
     */
    public function agendaPada(DateTimeInterface $tanggal, ?int $unitId = null): Collection
    {
        $hari = CarbonImmutable::instance($tanggal)->toDateString();

        return $this->query($unitId)
            ->whereDate('tanggal_mulai', '<=', $hari)
            ->whereDate('tanggal_selesai', '>=', $hari)
            ->get();
    }

    /**
     * @return Builder<KalenderEvent>
     */
    private function query(?int $unitId): Builder
    {
        return KalenderEvent::query()
            ->withoutGlobalScope('unit')
            ->where(fn (Builder $q) => $q->whereNull('unit_id')->when($unitId !== null, fn (Builder $q) => $q->orWhere('unit_id', $unitId)));
    }
}
