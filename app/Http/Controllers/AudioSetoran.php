<?php

namespace App\Http\Controllers;

use App\Agent\Actor;
use App\Models\SetoranHafalan;
use App\Models\User;
use App\Support\Portal\KonteksPortal;
use App\Support\Tahfidz\AksesAudio;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Pemutaran rekaman setoran dari disk privat, mendukung `Range` (206) supaya bisa digeser. Tanpa rute tulis. */
final class AudioSetoran extends Controller
{
    public function panel(Request $request, int $setoran): BinaryFileResponse
    {
        /** @var User $user */
        $user = $request->user();
        $s = $this->setoran($setoran);
        abort_unless(AksesAudio::bolehDengar(Actor::fromUser($user), $s), 403);

        return $this->kirim($s);
    }

    public function portal(int $setoran): BinaryFileResponse
    {
        $s = $this->setoran($setoran);
        abort_unless(app(KonteksPortal::class)->milik($s->santri_id), 403);

        return $this->kirim($s);
    }

    /** Setoran yang dibatalkan tidak ditemukan, jadi rekamannya ikut tertutup. */
    private function setoran(int $id): SetoranHafalan
    {
        return SetoranHafalan::query()->withoutGlobalScopes(['unit', 'kelas'])->with('audio')->findOrFail($id);
    }

    private function kirim(SetoranHafalan $s): BinaryFileResponse
    {
        abort_if($s->audio === null || ! Storage::disk('local')->exists($s->audio->path), 404);

        return new BinaryFileResponse(Storage::disk('local')->path($s->audio->path), 200, [
            'Content-Type' => $s->audio->mime, 'Content-Disposition' => 'inline; filename="setoran-'.$s->id.'"', 'Accept-Ranges' => 'bytes',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ], public: false);
    }
}
