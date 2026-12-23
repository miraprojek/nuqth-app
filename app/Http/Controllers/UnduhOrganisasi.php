<?php

namespace App\Http\Controllers;

use App\Actions\Organisasi\CatatEksporPengurus;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Channel;
use App\Models\MasaKhidmat;
use App\Models\User;
use App\Support\Organisasi\EksporPengurus;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Unduhan organisasi (Tahap 12G-1), di dalam panel sehingga 2FA dan cakupan unit berlaku. */
final class UnduhOrganisasi extends Controller
{
    public function pengurus(Request $request, int $masa): BinaryFileResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            app(ActionRunner::class)->run(app(CatatEksporPengurus::class), Actor::fromUser($user, Channel::Web, $request->ip(), $request->userAgent()), ['masa_khidmat_id' => $masa]);
        } catch (AuthorizationException) {
            abort(403, 'Anda tidak berhak mengekspor susunan pengurus.');
        }

        $m = MasaKhidmat::query()->findOrFail($masa);

        return response()->download(EksporPengurus::buat($m), 'pengurus-'.Str::slug($m->penerbit().'-'.$m->nama).'.xlsx', ['Cache-Control' => 'private, no-store'])->deleteFileAfterSend();
    }
}
