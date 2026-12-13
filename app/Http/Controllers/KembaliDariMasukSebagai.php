<?php

namespace App\Http\Controllers;

use App\Actions\Akun\AkhiriMasukSebagai;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Channel;
use App\Support\PengalihSesi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Mengakhiri sesi "masuk sebagai" dan kembali ke akun Super Admin asal.
 */
class KembaliDariMasukSebagai extends Controller
{
    public function __invoke(Request $request, ActionRunner $runner): RedirectResponse
    {
        $diwakili = $request->user()?->getAuthIdentifier();
        $asal = PengalihSesi::kembali();

        abort_if($asal === null, 403, 'Anda tidak sedang masuk sebagai pengguna lain.');

        $runner->run(app(AkhiriMasukSebagai::class), Actor::fromUser($asal, Channel::Web, $request->ip(), $request->userAgent()), [
            'user_id' => $diwakili,
        ]);

        return redirect('/admin/pengguna');
    }
}
