<?php

namespace App\Actions\Portal;

use App\Actions\Action;
use App\Actions\Ijazah\AjukanIjazah;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;

/** Santri, wali, atau alumni mengajukan ijazah pondok miliknya dari Portal (Tahap 12D-2). R1. Aturannya sama dengan AjukanIjazah. */
final class AjukanIjazahPortal extends Action
{
    use KepemilikanPortal;

    public function __construct(private readonly AjukanIjazah $ajukan) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Ajukan ijazah dari portal';
    }

    public function permission(): string
    {
        return 'portal.ijazah_ajukan';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->milikPortal($actor, self::id($input, 'santri_id'));
    }

    public function rules(array $input): array
    {
        return ['santri_id' => ['required', 'integer', 'exists:santri,id,deleted_at,NULL'], 'catatan' => ['nullable', 'string', 'max:500']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        return $this->ajukan->ajukan($actor, (int) $input['santri_id'], 'portal', $input['catatan'] ?? null);
    }
}
