<?php

namespace App\Actions\Lisan;

use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use Illuminate\Support\Str;

/**
 * Buat/putar atau matikan token Layar Ruang Tunggu publik event (Tahap 12C-2, D-158). Tautan lama langsung mati. R2.
 *
 * Input: ujian_event_id, matikan? (bool).
 */
final class PutarTokenLayar extends AksiLisan
{
    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Putar token layar ruang tunggu';
    }

    public function rules(array $input): array
    {
        return ['ujian_event_id' => ['required', 'integer', self::eventAda()], 'matikan' => ['sometimes', 'boolean']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $event = self::event($input['ujian_event_id']);
        abort_if($event === null, 404);
        self::pastikanBelumSelesai($event);
        $ada = $event->layar_token !== null;
        $event->forceFill(['layar_token' => ! empty($input['matikan']) ? null : Str::random(40)])->save();

        // Token tidak dicatat di audit: cukup fakta diputar/dimatikan.
        return ActionResult::ok(data: ['aktif' => $event->layar_token !== null], subject: $event, before: ['aktif' => $ada], after: ['aktif' => $event->layar_token !== null],
            message: $event->layar_token === null ? 'Layar ruang tunggu dimatikan.' : 'Tautan layar ruang tunggu baru dibuat; tautan lama tidak berlaku.');
    }
}
