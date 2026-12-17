<?php

namespace App\Http\Middleware;

use App\Agent\ActorContext;
use App\Mcp\AgentKonteks;
use App\Models\AgentToken;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Otentikasi endpoint MCP `POST /mcp` (D-125): hanya `Authorization: Bearer nqa_…` token agent.
 * Token dicabut/kedaluwarsa, IP di luar daftar, atau penanggung jawab nonaktif → 401/403 tanpa menyentuh server MCP.
 */
final class OtentikasiAgent
{
    private const PESAN = [
        'dicabut' => 'Token agent sudah dicabut.',
        'kedaluwarsa' => 'Token agent sudah kedaluwarsa. Minta admin memperpanjangnya.',
        'ip_ditolak' => 'Alamat IP ini tidak diizinkan untuk token agent tersebut.',
        'penanggung_jawab_nonaktif' => 'Penanggung jawab token agent ini nonaktif.',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $token = AgentToken::temukan((string) $request->bearerToken());

        if ($token === null) {
            return $this->tolak(401, 'tidak_terautentikasi', 'Kirim header `Authorization: Bearer nqa_…` berisi token agent yang valid.');
        }

        $masalah = AgentKonteks::masalah($token, $request->ip());

        if ($masalah !== null) {
            return $this->tolak($masalah === 'ip_ditolak' ? 403 : 401, $masalah, self::PESAN[$masalah]);
        }

        $token->forceFill(['terakhir_dipakai_pada' => now()])->saveQuietly();
        $konteks = AgentKonteks::dariToken($token, $request->ip(), $request->userAgent());
        AgentKonteks::pasang($konteks);

        try {
            /** @var Response */
            return ActorContext::run($konteks->actor, fn (): Response => $next($request));
        } finally {
            AgentKonteks::pasang(null);
        }
    }

    private function tolak(int $status, string $kode, string $pesan): JsonResponse
    {
        return new JsonResponse(['jsonrpc' => '2.0', 'error' => ['code' => -32001, 'message' => $pesan, 'data' => ['kode' => $kode]], 'id' => null], $status,
            ['WWW-Authenticate' => 'Bearer realm="nuqth-mcp"']);
    }
}
