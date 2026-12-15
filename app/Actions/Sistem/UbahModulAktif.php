<?php

namespace App\Actions\Sistem;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Support\FeatureFlags;
use Illuminate\Validation\Rule;

/**
 * Menyalakan/mematikan satu modul, global atau per unit (SPEC §6.15 "Modul aktif").
 *
 * R3: AI agent tidak boleh mengubah modul aktif.
 */
final class UbahModulAktif extends Action
{
    public function __construct(private readonly FeatureFlags $features) {}

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Ubah modul aktif';
    }

    public function permission(): string
    {
        return 'modul.update';
    }

    public function rules(array $input): array
    {
        return [
            'key' => ['required', 'string', Rule::in(array_keys($this->features->modules()))],
            'enabled' => ['required', 'boolean'],
            'unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')->whereNull('deleted_at')],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $key = (string) $input['key'];
        $unitId = isset($input['unit_id']) ? (int) $input['unit_id'] : null;
        $enabled = (bool) $input['enabled'];

        $before = $this->features->enabled($key, $unitId);
        $flag = $this->features->set($key, $enabled, $unitId);

        return ActionResult::ok(
            data: ['key' => $key, 'enabled' => $enabled, 'unit_id' => $unitId],
            subject: $flag,
            before: ['enabled' => $before],
            after: ['enabled' => $enabled],
        );
    }
}
