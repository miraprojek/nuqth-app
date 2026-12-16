<?php

namespace App\Mutu;

use App\Agent\Actor;
use App\Support\AksesUnit;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;

/**
 * Konteks perhitungan Rapor Pondok: tanggal acuan dan cakupan unit (null = semua unit).
 * Indikator memakai kueri DB::table() dan membatasi unit secara eksplisit lewat batasiUnit().
 */
final readonly class KonteksRapor
{
    /** @param  list<int>|null  $unitIds */
    public function __construct(
        public CarbonImmutable $tanggal,
        public ?array $unitIds = null,
    ) {}

    public static function untuk(?Actor $actor = null, ?CarbonInterface $tanggal = null): self
    {
        $ids = $actor === null ? null : AksesUnit::ids($actor);
        if ($ids !== null) {
            $ids = array_map('intval', $ids);
            sort($ids);
        }

        return new self(CarbonImmutable::instance($tanggal ?? now())->startOfDay(), $ids);
    }

    /** Kunci cakupan untuk cache & snapshot: "semua" atau "unit:1,2". */
    public function cakupan(): string
    {
        return $this->unitIds === null ? 'semua' : 'unit:'.implode(',', $this->unitIds);
    }

    /** Tanggal awal jendela N hari yang berakhir pada tanggal acuan (inklusif). */
    public function mulai(int $hari): CarbonImmutable
    {
        return $this->tanggal->subDays(max(1, $hari) - 1);
    }

    /** Batasi kueri ke unit cakupan; $termasukNull untuk data milik pondok (unit_id null). */
    public function batasiUnit(Builder $q, string $kolom, bool $termasukNull = false): Builder
    {
        if ($this->unitIds === null) {
            return $q;
        }

        $ids = $this->unitIds;

        return $q->where(fn (Builder $w) => $w->whereIn($kolom, $ids)->when($termasukNull, fn (Builder $n) => $n->orWhereNull($kolom)));
    }
}
