<?php

namespace App\Actions\Keuangan;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusDokumen;
use App\Models\Anggaran;

/**
 * Sahkan anggaran (dikunci; realisasi dibandingkan terhadap versi ini). Pengesah harus berbeda dari penyusun. R2.
 *
 * Input: id
 */
final class SahkanAnggaran extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Sahkan anggaran';
    }

    public function permission(): string
    {
        return 'anggaran.sahkan';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Anggaran::class, self::id($input, 'id'));
    }

    public function rules(array $input): array
    {
        return ['id' => ['required', 'integer', 'exists:anggaran,id']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $a = Anggaran::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail((int) $input['id']);

        if ($a->status !== StatusDokumen::Draf) {
            return ActionResult::rejected('Anggaran sudah disahkan.');
        }

        if ($actor->userId !== null && $actor->userId === ($a->updated_by ?? $a->created_by)) {
            return ActionResult::rejected('Anggaran harus disahkan oleh pejabat selain penyusunnya.');
        }

        $a->forceFill(['status' => StatusDokumen::Disahkan, 'disahkan_oleh' => $actor->userId, 'disahkan_pada' => now()])->save();

        return ActionResult::ok(data: ['id' => $a->id], subject: $a, before: ['status' => 'draf'], after: ['status' => 'disahkan'], message: "Anggaran {$a->nama} disahkan.");
    }
}
