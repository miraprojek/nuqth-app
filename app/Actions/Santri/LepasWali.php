<?php

namespace App\Actions\Santri;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Santri;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Melepas hubungan wali dari santri (data wali tetap ada). R2. */
final class LepasWali extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Lepas '.mb_strtolower(istilah('wali'));
    }

    public function permission(): string
    {
        return 'wali.update';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Santri::class, self::id($input, 'santri_id'));
    }

    public function rules(array $input): array
    {
        return [
            'santri_id' => ['required', 'integer', Rule::exists('santri', 'id')->whereNull('deleted_at')],
            'wali_id' => ['required', 'integer'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $santri = Santri::query()->withoutGlobalScopes()->findOrFail($input['santri_id']);

        if ($santri->wali()->newPivotQuery()->where('wali_id', $input['wali_id'])->doesntExist()) {
            throw ValidationException::withMessages(['wali_id' => 'Wali ini tidak terhubung dengan santri tersebut.']);
        }

        $santri->wali()->detach((int) $input['wali_id']);

        return ActionResult::ok(
            data: ['santri_id' => $santri->id, 'wali_id' => (int) $input['wali_id']],
            subject: $santri,
            before: ['wali_id' => (int) $input['wali_id']],
            after: ['wali_id' => null],
            message: istilah('wali').' dilepas.',
        );
    }
}
