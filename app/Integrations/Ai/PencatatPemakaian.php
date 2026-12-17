<?php

namespace App\Integrations\Ai;

use App\Models\AiPemakaian;

/** Mencatat setiap permintaan AI ke `ai_pemakaian` dengan estimasi biaya bulat rupiah (D-128). */
final class PencatatPemakaian
{
    public function catat(PermintaanAi $p, string $status, ?string $penyedia = null, int $masuk = 0, int $keluar = 0, int $durasiMs = 0): AiPemakaian
    {
        [$kode, $model] = $penyedia !== null && str_contains($penyedia, ':') ? explode(':', $penyedia, 2) : [$penyedia, null];

        return AiPemakaian::query()->create([
            'user_id' => $p->userId,
            'agent_token_id' => $p->agentTokenId,
            'fitur' => $p->fitur,
            'penyedia' => $kode,
            'model' => $model,
            'token_masuk' => $masuk,
            'token_keluar' => $keluar,
            'biaya' => self::biaya((string) $kode, $masuk, $keluar),
            'status' => $status,
            'durasi_ms' => $durasiMs,
        ]);
    }

    public static function biaya(string $kode, int $masuk, int $keluar): int
    {
        [$tarifMasuk, $tarifKeluar] = config("nuqth_ai.tarif.{$kode}", [0, 0]);

        return (int) round(($masuk * (int) $tarifMasuk + $keluar * (int) $tarifKeluar) / 1_000_000);
    }
}
