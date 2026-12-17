<?php

namespace App\Http\Controllers;

use App\Api\Dokumentasi\SpesifikasiOpenApi;
use App\Api\Katalog;
use App\Api\Masalah;
use App\Api\Skop;
use Filament\Facades\Filament;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Dokumentasi REST API v1 (SPEC §12): `/docs/api` & `/docs/api/openapi.json`, hanya pemegang izin `api.view`. */
final class DokumentasiApiController
{
    public function index(Request $request): View|RedirectResponse
    {
        if (($tolak = $this->periksa($request)) !== null) {
            return $tolak;
        }

        $spek = SpesifikasiOpenApi::bangun();
        $grup = [];
        foreach (Katalog::semua() as $e) {
            $grup[$e->grup][] = $e;
        }

        return view('docs.api', [
            'spek' => $spek,
            'grup' => $grup,
            'skop' => Skop::semua(),
            'masalah' => Masalah::DAFTAR,
            'event' => (array) config('nuqth_webhook.event', []),
        ]);
    }

    public function json(Request $request): JsonResponse|RedirectResponse
    {
        if (($tolak = $this->periksa($request)) !== null) {
            return $tolak;
        }

        return response()->json(SpesifikasiOpenApi::bangun(), 200, ['Cache-Control' => 'no-store'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }

    private function periksa(Request $request): ?RedirectResponse
    {
        $user = $request->user();

        if ($user === null) {
            return redirect()->guest(Filament::getPanel('admin')->getLoginUrl() ?? '/admin/login');
        }

        abort_unless($user->can('api.view'), 403, 'Dokumentasi API hanya untuk admin yang berizin.');

        return null;
    }
}
