<?php

namespace App\Queries;

use App\Enums\Hari;
use App\Enums\JenisKalender;
use App\Models\KalenderEvent;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use DateTimeInterface;
use Illuminate\Support\Collection;

/**
 * Hari efektif kehadiran (SPEC §6.1 "hari libur tidak dihitung alpa", D-033):
 * hari sekolah (pengaturan `absensi.hari_sekolah`) yang tidak ditandai libur di kalender akademik.
 * Agenda `efektif_khusus` menjadikan tanggal itu efektif walau bukan hari sekolah atau libur.
 */
final class HariEfektif
{
    public function __construct(private readonly KalenderAkademik $kalender) {}

    /** @return list<int> hari ISO-8601 (1 = Senin) */
    public static function hariSekolah(): array
    {
        $hari = pengaturan('absensi.hari_sekolah', [6, 7, 1, 2, 3, 4]);

        return array_values(array_map('intval', is_array($hari) ? $hari : []));
    }

    public function isEfektif(DateTimeInterface $tanggal, ?int $unitId): bool
    {
        return $this->alasanTidakEfektif($tanggal, $unitId) === null;
    }

    /** Null bila efektif; selain itu kalimat penjelasan untuk pengguna. */
    public function alasanTidakEfektif(DateTimeInterface $tanggal, ?int $unitId): ?string
    {
        $agenda = $this->kalender->agendaPada($tanggal, $unitId);

        return $this->alasan(CarbonImmutable::instance($tanggal), $agenda);
    }

    /**
     * Daftar tanggal efektif (Y-m-d) dalam rentang inklusif.
     *
     * @return list<string>
     */
    public function daftar(DateTimeInterface $mulai, DateTimeInterface $selesai, ?int $unitId): array
    {
        $mulai = CarbonImmutable::instance($mulai)->startOfDay();
        $selesai = CarbonImmutable::instance($selesai)->startOfDay();

        if ($selesai->lessThan($mulai)) {
            return [];
        }

        $agenda = KalenderEvent::query()
            ->withoutGlobalScope('unit')
            ->where(fn ($q) => $q->whereNull('unit_id')->when($unitId !== null, fn ($q) => $q->orWhere('unit_id', $unitId)))
            ->whereDate('tanggal_mulai', '<=', $selesai)
            ->whereDate('tanggal_selesai', '>=', $mulai)
            ->get();

        $hasil = [];

        foreach (CarbonPeriod::create($mulai, $selesai) as $hari) {
            $hari = CarbonImmutable::instance($hari);
            $pada = $agenda->filter(fn (KalenderEvent $e): bool => $hari->betweenIncluded($e->tanggal_mulai->startOfDay(), $e->tanggal_selesai->startOfDay()));

            if ($this->alasan($hari, $pada) === null) {
                $hasil[] = $hari->toDateString();
            }
        }

        return $hasil;
    }

    /**
     * @param  Collection<int, KalenderEvent>  $agenda
     */
    private function alasan(CarbonImmutable $tanggal, Collection $agenda): ?string
    {
        if ($agenda->contains(fn (KalenderEvent $e): bool => $e->jenis === JenisKalender::EfektifKhusus)) {
            return null;
        }

        $libur = $agenda->first(fn (KalenderEvent $e): bool => $e->jenis === JenisKalender::Libur);

        if ($libur !== null) {
            return "Tanggal {$tanggal->format('d/m/Y')} libur: {$libur->judul}.";
        }

        if (! in_array($tanggal->isoWeekday(), self::hariSekolah(), true)) {
            return 'Hari '.Hari::from($tanggal->isoWeekday())->getLabel()." bukan hari sekolah ({$tanggal->format('d/m/Y')}).";
        }

        return null;
    }
}
