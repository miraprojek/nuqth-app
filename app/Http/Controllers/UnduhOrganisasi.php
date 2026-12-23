<?php

namespace App\Http\Controllers;

use App\Actions\Organisasi\CatatEksporPengurus;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\Channel;
use App\Models\MasaKhidmat;
use App\Models\SopVersi;
use App\Models\User;
use App\Queries\Organisasi\SopPegawai;
use App\Support\Organisasi\EksporPengurus;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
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

    /** Berkas PDF satu versi SOP: sasaran hanya versi berlaku, pengelola mutu semua versi di cakupan unitnya. */
    public function sop(Request $request, int $versi): Response
    {
        /** @var User $user */
        $user = $request->user();
        $v = SopVersi::query()->findOrFail($versi);
        abort_unless(SopPegawai::bolehBaca($user, $v), 403, 'SOP ini tidak ditujukan untuk Anda.');
        abort_unless($v->berkas !== null && Storage::disk('local')->exists($v->berkas), 404);

        return UnduhIjazah::kirim((string) Storage::disk('local')->get($v->berkas), 'application/pdf', "sop-{$v->sop_id}-v{$v->versi}.pdf");
    }
}
