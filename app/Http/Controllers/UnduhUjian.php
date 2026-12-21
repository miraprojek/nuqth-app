<?php

namespace App\Http\Controllers;

use App\Actions\Ujian\CatatCetakUjian;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Channel;
use App\Models\UjianEvent;
use App\Models\User;
use App\Support\Ujian\KalenderIcs;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pusat cetak event ujian tulis & lisan (Tahap 12C-2). Rute di panel admin; setiap unduhan tercatat lewat CatatCetakUjian.
 */
class UnduhUjian extends Controller
{
    public function __construct(private readonly ActionRunner $runner) {}

    public function ics(Request $request, UjianEvent $ujianEvent): Response
    {
        $this->catat($request, $ujianEvent, 'kalender', 'ics');

        return response(KalenderIcs::untuk($ujianEvent), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.Str::slug($ujianEvent->nama).'.ics"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** @param  array<string, scalar|null>  $rincian */
    private function catat(Request $request, UjianEvent $event, string $jenis, string $format = 'pdf', array $rincian = []): void
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $hasil = $this->runner->run(app(CatatCetakUjian::class), Actor::fromUser($user, Channel::Web, $request->ip(), $request->userAgent()),
                array_filter(['ujian_event_id' => $event->id, 'jenis' => $jenis, 'format' => $format, 'rincian' => array_filter($rincian, fn (mixed $v): bool => $v !== null) ?: null]));
        } catch (AuthorizationException) {
            abort(403, 'Anda tidak berhak mengunduh dokumen ini.');
        } catch (ValidationException $e) {
            abort(422, implode(' ', $e->validator->errors()->all()));
        }

        abort_unless($hasil->isOk(), 403, (string) $hasil->message);
    }
}
