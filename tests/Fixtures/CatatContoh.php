<?php

namespace Tests\Fixtures;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Setting;

/**
 * Action uji: menulis satu baris `settings` dengan risiko & modul yang bisa diatur.
 */
final class CatatContoh extends Action
{
    public function __construct(
        private readonly Risk $risk = Risk::R1,
        private readonly ?string $feature = null,
        private readonly ?string $permission = 'contoh.catat',
    ) {}

    public function risk(): Risk
    {
        return $this->risk;
    }

    public function feature(): ?string
    {
        return $this->feature;
    }

    public function permission(): ?string
    {
        return $this->permission;
    }

    public function rules(array $input): array
    {
        return [
            'nilai' => ['required', 'string', 'max:20'],
            'no_hp' => ['nullable', 'string'],
            'password' => ['nullable', 'string'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $setting = Setting::query()->create(['key' => 'contoh.nilai', 'value' => $input['nilai']]);

        return ActionResult::ok(
            data: ['id' => $setting->id],
            subject: $setting,
            before: null,
            after: ['nilai' => $input['nilai']],
        );
    }
}
