<?php

namespace App\Actions\Alumni;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;

/** Mencatat ekspor data alumni ke Excel (Tahap 12D-2). R1. Berkasnya disusun RingkasanAlumni::tulisExcel. */
final class EksporAlumni extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Ekspor data alumni';
    }

    public function permission(): string
    {
        return 'alumni.ekspor';
    }

    public function feature(): string
    {
        return 'alumni';
    }

    public function rules(array $input): array
    {
        return ['jumlah' => ['required', 'integer', 'min:0'], 'saringan' => ['nullable', 'array']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        return ActionResult::ok(before: [], after: ['jumlah' => (int) $input['jumlah'], 'saringan' => $input['saringan'] ?? []], message: 'Ekspor dicatat.');
    }
}
