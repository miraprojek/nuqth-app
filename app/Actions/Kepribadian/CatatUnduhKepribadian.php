<?php

namespace App\Actions\Kepribadian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\LaporanKepribadian;
use App\Models\LaporanKepribadianCetak;
use App\Support\Kepribadian\AksesKepribadian;
use Illuminate\Validation\Rule;

/** Memeriksa hak dan mencatat setiap unduhan Laporan Kepribadian. Portal memanggilnya sebagai sistem setelah memeriksa kepemilikan. R1. */
final class CatatUnduhKepribadian extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Unduh laporan kepribadian';
    }

    public function permission(): string
    {
        return 'kepribadian.cetak';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && (($input['jenis'] ?? null) === 'massal'
            ? AksesKepribadian::seluruhKelas($actor, LaporanKepribadianCetak::query()->withoutGlobalScope('unit')->find(self::id($input, 'id'))?->kelas)
            : AksesKepribadian::laporan($actor, LaporanKepribadian::query()->withoutGlobalScope('unit')->find(self::id($input, 'id'))));
    }

    public function rules(array $input): array
    {
        return ['jenis' => ['required', Rule::in(['laporan', 'massal'])], 'id' => ['required', 'integer']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $l = $input['jenis'] === 'laporan' ? LaporanKepribadian::query()->withoutGlobalScope('unit')->find($input['id']) : LaporanKepribadianCetak::query()->withoutGlobalScope('unit')->find($input['id']);

        return ActionResult::ok(subject: $l, before: [], after: ['jenis' => $input['jenis'], 'id' => $input['id'], 'kanal' => $actor->isSystem() ? 'portal' : 'panel'], message: 'Unduhan dicatat.');
    }
}
