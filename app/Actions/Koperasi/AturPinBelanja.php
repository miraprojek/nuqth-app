<?php

namespace App\Actions\Koperasi;

use App\Actions\Action;
use App\Actions\Portal\KepemilikanPortal;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\BatasBelanja;
use App\Support\Koperasi\PinBelanja;

/**
 * Wali memasang atau mengganti PIN belanja anaknya dari Portal (D-209). R1.
 *
 * Input: santri_id, pin_baru, pin_baru_confirmation
 */
final class AturPinBelanja extends Action
{
    use KepemilikanPortal;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Atur PIN belanja';
    }

    public function permission(): string
    {
        return 'koperasi.batas_wali';
    }

    public function feature(): string
    {
        return 'koperasi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->anakWali($actor, self::id($input, 'santri_id'));
    }

    public function rules(array $input): array
    {
        return [
            'santri_id' => ['required', 'integer', 'exists:santri,id'],
            'pin_baru' => ['required', 'string', 'digits:6', 'confirmed'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $id = (int) $input['santri_id'];
        $sebelum = PinBelanja::status(BatasBelanja::query()->where('santri_id', $id)->lockForUpdate()->first());
        $b = PinBelanja::pasang(BatasBelanja::query()->firstOrCreate(['santri_id' => $id]), (string) $input['pin_baru'], $actor->userId);

        return ActionResult::ok(data: ['status_pin' => 'aktif'], subject: $b, before: ['status_pin' => $sebelum], after: ['status_pin' => 'aktif'], message: 'PIN belanja tersimpan.');
    }
}
