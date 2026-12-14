<?php

namespace App\Http\Controllers\Perangkat;

use App\Actions\Absensi\AbsenWajahKiosk;
use App\Actions\Absensi\TempelKartu;
use App\Actions\Action;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Http\Controllers\Controller;
use App\Models\PerangkatAbsen;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * API perangkat absen (SPEC §6.4): dipakai pembaca RFID (`/api/perangkat/v1/*`, Bearer) dan
 * tablet kiosk (`/kiosk/*`, cookie). Respons hanya status, nama, pesan — tanpa token/embedding/NIK.
 */
final class ApiPerangkat extends Controller
{
    public function __construct(private readonly ActionRunner $runner) {}

    public function ping(Request $request): JsonResponse
    {
        $perangkat = self::perangkat($request);
        $perangkat->forceFill(['terakhir_aktif' => now()])->saveQuietly();

        return response()->json([
            'status' => 'ok',
            'data' => [
                'nama' => $perangkat->nama,
                'jenis' => $perangkat->jenis->value,
                'mode' => $perangkat->mode->value,
                'mode_label' => $perangkat->mode->getLabel(),
                'waktu_server' => now()->toIso8601String(),
            ],
        ]);
    }

    public function tempel(Request $request): JsonResponse
    {
        return $this->jalankan($request, app(TempelKartu::class), $request->only(['uid', 'waktu']));
    }

    public function wajah(Request $request): JsonResponse
    {
        return $this->jalankan($request, app(AbsenWajahKiosk::class), ['embedding' => $request->input('embedding')]);
    }

    /** @param array<string, mixed> $input */
    private function jalankan(Request $request, Action $action, array $input): JsonResponse
    {
        $actor = Actor::perangkat(self::perangkat($request)->id, $request->ip(), $request->userAgent());

        try {
            $hasil = $this->runner->run($action, $actor, $input);
        } catch (ValidationException $e) {
            return response()->json(['status' => 'invalid', 'message' => 'Data tidak valid.', 'errors' => $e->errors()], 422);
        } catch (AuthorizationException $e) {
            return response()->json(['status' => 'rejected', 'message' => $e->getMessage()], 403);
        }

        return response()->json($hasil->toArray(), $hasil->isOk() ? 200 : 422);
    }

    private static function perangkat(Request $request): PerangkatAbsen
    {
        $perangkat = $request->attributes->get('perangkat');
        abort_unless($perangkat instanceof PerangkatAbsen, 401);

        return $perangkat;
    }
}
