<?php

namespace App\Mcp\Tools\Potensi;

use App\Mcp\AgentKonteks;
use App\Models\PotensiSesi;
use App\Support\Potensi\AksesPotensi;
use Illuminate\Auth\Access\AuthorizationException;

/** Sesi potensi dan rombelnya yang boleh dibaca token. */
final class SesiTerjangkau
{
    /**
     * @return array{0: PotensiSesi, 1: list<int>}
     *
     * @throws AuthorizationException
     */
    public static function temukan(AgentKonteks $konteks, int $id): array
    {
        $sesi = AksesPotensi::sesi($konteks->actor)->with('instrumen')->findOrFail($id);
        $kelas = AksesPotensi::kelasSesi($konteks->actor, $sesi);

        return $kelas === [] ? throw new AuthorizationException : [$sesi, $kelas];
    }
}
