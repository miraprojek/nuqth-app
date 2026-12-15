<?php

namespace App\Queries\Keuangan;

use App\Enums\Dana;
use App\Models\Unit;
use Illuminate\Support\Carbon;

/**
 * Filter laporan keuangan: periode (dari–sampai), unit (null = konsolidasi yayasan), dana (null = semua).
 */
final readonly class FilterLaporan
{
    public function __construct(
        public string $dari,
        public string $sampai,
        public ?int $unitId = null,
        public ?Dana $dana = null,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public static function dari(array $input): self
    {
        $sampai = Carbon::parse(is_string($input['sampai'] ?? null) && $input['sampai'] !== '' ? $input['sampai'] : Carbon::today()->toDateString());
        $dari = Carbon::parse(is_string($input['dari'] ?? null) && $input['dari'] !== '' ? $input['dari'] : $sampai->copy()->startOfYear()->toDateString());

        if ($dari->gt($sampai)) {
            [$dari, $sampai] = [$sampai, $dari];
        }

        return new self(
            $dari->toDateString(),
            $sampai->toDateString(),
            is_numeric($input['unit_id'] ?? null) ? (int) $input['unit_id'] : null,
            Dana::tryFrom((string) ($input['dana'] ?? '')),
        );
    }

    public function sebelumDari(): string
    {
        return Carbon::parse($this->dari)->subDay()->toDateString();
    }

    public function label(): string
    {
        $unit = $this->unitId !== null ? (string) (Unit::query()->withoutGlobalScopes()->whereKey($this->unitId)->value('nama') ?? 'Unit') : 'Konsolidasi yayasan';
        $dana = $this->dana?->getLabel() ?? 'Semua dana';

        return Carbon::parse($this->dari)->translatedFormat('j F Y').' – '.Carbon::parse($this->sampai)->translatedFormat('j F Y')." · {$unit} · {$dana}";
    }

    /** @return array<string, string|int|null> */
    public function toArray(): array
    {
        return ['dari' => $this->dari, 'sampai' => $this->sampai, 'unit_id' => $this->unitId, 'dana' => $this->dana?->value];
    }
}
