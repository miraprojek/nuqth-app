<?php

namespace App\Actions\Ijazah;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\AlumniBerkas;
use App\Models\Ijazah;
use App\Models\IjazahPengajuan;
use App\Models\Unit;
use App\Support\AksesUnit;
use Illuminate\Validation\Rule;

/** Mencatat unduhan/pratinjau ijazah dan scan arsip dari panel (Tahap 12D-2). R1. */
final class CatatUnduhIjazah extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Unduh ijazah';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return match ($input['jenis'] ?? null) {
            'ijazah' => $actor->can('ijazah.view') && $this->bolehUnitTarget($actor, Ijazah::class, self::id($input, 'id')),
            'pengajuan' => $actor->can('ijazah.view') && $this->bolehUnitTarget($actor, IjazahPengajuan::class, self::id($input, 'id')),
            'contoh' => $actor->can('ijazah.view') && $this->bolehUnitTarget($actor, Unit::class, self::id($input, 'id'), 'id'),
            'berkas' => ($actor->can('ijazah.view') || $actor->can('alumni.berkas')) && self::bolehBerkas($actor, self::id($input, 'id')),
            default => true,
        };
    }

    public function rules(array $input): array
    {
        return ['jenis' => ['required', Rule::in(['ijazah', 'pengajuan', 'contoh', 'berkas'])], 'id' => ['required', 'integer']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        return ActionResult::ok(before: [], after: ['jenis' => $input['jenis'], 'id' => (int) $input['id']], message: 'Unduhan dicatat.');
    }

    /** Scan boleh dibuka dari unit pemiliknya, atau dari unit ijazah umum yang memakai scan itu (santri dua rombel). */
    private static function bolehBerkas(Actor $actor, ?int $id): bool
    {
        $b = AlumniBerkas::query()->with(['santri', 'alumni'])->find($id);

        return $b === null || AksesUnit::boleh($actor, $b->santri->unit_id ?? $b->alumni?->unit_id)
            || Ijazah::query()->withoutGlobalScopes()->where('alumni_berkas_id', $b->id)->pluck('unit_id')->contains(fn (int $u): bool => AksesUnit::boleh($actor, $u));
    }
}
