<?php

namespace App\Mcp\Tools\Keuangan;

use App\Mcp\AgentKonteks;
use App\Support\AksesUnit;
use Illuminate\Validation\ValidationException;

/** Unit yang boleh dihitung laporan keuangan untuk token (laporan dihitung per unit; token terbatas tidak boleh melihat agregat lintas unit). */
final class CakupanUnitKeuangan
{
    /** @return list<int|null> null = semua unit (hanya untuk token tanpa batas unit). */
    public static function unit(AgentKonteks $konteks, mixed $diminta): array
    {
        $ids = AksesUnit::ids($konteks->actor);
        $unit = is_numeric($diminta) ? (int) $diminta : null;

        if ($ids === null) {
            return [$unit];
        }

        if ($unit !== null) {
            if (! in_array($unit, $ids, true)) {
                throw ValidationException::withMessages(['unit_id' => 'Unit di luar cakupan token.']);
            }

            return [$unit];
        }

        return $ids;
    }
}
