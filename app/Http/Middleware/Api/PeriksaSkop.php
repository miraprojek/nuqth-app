<?php

namespace App\Http\Middleware\Api;

use App\Agent\Actor;
use App\Agent\AuditLogger;
use App\Api\Masalah;
use App\Api\Skop;
use App\Models\TokenApi;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `skop:a,b` — token wajib memiliki SEMUA skop yang disebut (SPEC §13.4). Akses lewat skop bertanda
 * sensitif dicatat ke audit sebagai `api.akses_sensitif` (tanpa isi data, hanya jalur & jumlah).
 */
final class PeriksaSkop
{
    public function handle(Request $request, Closure $next, string ...$skop): Response
    {
        $token = $request->attributes->get('token_api');

        if (! $token instanceof TokenApi) {
            return Masalah::respons('tidak_terautentikasi');
        }

        $kurang = array_values(array_filter($skop, fn (string $s): bool => ! $token->can($s)));

        if ($kurang !== []) {
            return Masalah::respons('skop_kurang', 'Minta admin menambahkan skop: '.implode(', ', $kurang).'.', ['skop_dibutuhkan' => $kurang]);
        }

        $respons = $next($request);

        $dipakai = $request->attributes->get('skop_sensitif_dipakai');
        $sensitif = array_values(array_unique(array_filter([...$skop, ...(is_array($dipakai) ? array_map('strval', $dipakai) : [])], fn (string $s): bool => Skop::sensitif($s))));

        if ($sensitif !== [] && $respons->getStatusCode() < 400) {
            self::catatSensitif($request, $token, $sensitif, $respons);
        }

        return $respons;
    }

    /**
     * @param  list<string>  $skop
     */
    private static function catatSensitif(Request $request, TokenApi $token, array $skop, Response $respons): void
    {
        $data = json_decode((string) $respons->getContent(), true);

        $actor = $request->attributes->get('actor');
        if (! $actor instanceof Actor) {
            return;
        }

        app(AuditLogger::class)->catatAkses('api.akses_sensitif', 'Akses data sensitif lewat REST API', $actor, [
            'skop' => $skop,
            'metode' => $request->method(),
            'jalur' => '/'.$request->path(),
            'jumlah' => is_array($data) && isset($data['data']) && is_array($data['data']) && array_is_list($data['data']) ? count($data['data']) : 1,
        ]);
    }
}
