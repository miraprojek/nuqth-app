<?php

namespace App\Actions\Santri;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\HubunganWali;
use App\Models\Santri;
use Illuminate\Validation\Rule;

/** Menghubungkan wali ke santri atau mengubah hubungan/utama/notifikasi (pivot santri_wali). R2. */
final class HubungkanWali extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Hubungkan '.mb_strtolower(istilah('wali'));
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
            'wali_id' => ['required', 'integer', Rule::exists('wali', 'id')->whereNull('deleted_at')],
            'hubungan' => ['required', Rule::enum(HubunganWali::class)],
            'is_utama' => ['sometimes', 'boolean'],
            'boleh_terima_notif' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $santri = Santri::query()->withoutGlobalScopes()->findOrFail($input['santri_id']);
        $waliId = (int) $input['wali_id'];
        $pivotQuery = fn () => $santri->wali()->newPivotQuery();

        $lama = $pivotQuery()->where('wali_id', $waliId)->first();
        $adaUtamaLain = $pivotQuery()->where('wali_id', '!=', $waliId)->where('is_utama', true)->exists();

        $pivot = [
            'hubungan' => (string) $input['hubungan'],
            'is_utama' => (bool) ($input['is_utama'] ?? ($lama !== null ? (bool) $lama->is_utama : ! $adaUtamaLain)),
            'boleh_terima_notif' => (bool) ($input['boleh_terima_notif'] ?? ($lama !== null ? (bool) $lama->boleh_terima_notif : true)),
        ];

        if ($pivot['is_utama']) {
            $pivotQuery()->where('wali_id', '!=', $waliId)->update(['is_utama' => false]);
        }

        $before = $lama === null ? [] : [
            'wali_id' => $waliId,
            'hubungan' => $lama->hubungan,
            'is_utama' => (bool) $lama->is_utama,
            'boleh_terima_notif' => (bool) $lama->boleh_terima_notif,
        ];

        $santri->wali()->syncWithoutDetaching([$waliId => $pivot]);

        return ActionResult::ok(
            data: ['santri_id' => $santri->id, 'wali_id' => $waliId],
            subject: $santri,
            before: $before,
            after: ['wali_id' => $waliId, ...$pivot],
            message: istilah('wali').' dihubungkan.',
        );
    }
}
