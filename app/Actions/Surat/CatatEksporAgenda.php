<?php

namespace App\Actions\Surat;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use Illuminate\Validation\Rule;

/** Catat ekspor agenda surat masuk atau keluar. R1. Input: arah (masuk|keluar) */
final class CatatEksporAgenda extends Action
{
    private const IZIN = ['masuk' => ['surat.view', 'surat.masuk', 'surat.disposisi'], 'keluar' => ['surat.view', 'surat.keluar', 'surat_resmi.view']];

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Ekspor agenda surat';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return array_any(self::IZIN[$input['arah'] ?? ''] ?? [], fn (string $izin): bool => $actor->can($izin));
    }

    public function rules(array $input): array
    {
        return ['arah' => ['required', Rule::in(array_keys(self::IZIN))]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        return ActionResult::ok(data: $input, before: [], after: ['arah' => $input['arah'], 'format' => 'xlsx'], message: 'Ekspor dicatat.');
    }
}
