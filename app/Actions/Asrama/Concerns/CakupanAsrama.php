<?php

namespace App\Actions\Asrama\Concerns;

use App\Agent\Actor;
use App\Models\AsramaGedung;
use App\Models\Kamar;
use App\Support\AksesUnit;
use App\Support\Pembinaan\AksesPembinaan;

/**
 * Cakupan asrama: kamar mengikuti unit gedungnya; gedung bersama (unit null) hanya boleh dikelola pemegang
 * akses semua unit. Musyrif tanpa `asrama.kelola` hanya kamar yang ia bina (D-066).
 */
trait CakupanAsrama
{
    protected function bolehGedung(Actor $actor, ?int $gedungId): bool
    {
        $gedung = $gedungId === null ? null : AsramaGedung::query()->withoutGlobalScopes(['unit', 'kelas'])->find($gedungId);

        return $gedung === null || AksesUnit::boleh($actor, $gedung->unit_id);
    }

    protected function bolehKelolaKamar(Actor $actor, ?int $kamarId): bool
    {
        $kamar = $kamarId === null ? null : Kamar::query()->find($kamarId);

        return $kamar === null || $this->bolehGedung($actor, $kamar->asrama_gedung_id);
    }

    /** Kamar yang dibina (musyrif) atau, bagi pengelola, kamar di gedung unitnya / gedung bersama. */
    protected function bolehBinaKamar(Actor $actor, ?int $kamarId): bool
    {
        if ($kamarId === null) {
            return true;
        }

        $dibina = AksesPembinaan::kamar($actor);

        if ($dibina !== null) {
            return in_array($kamarId, $dibina, true);
        }

        $kamar = Kamar::query()->with('gedung')->find($kamarId);

        return $kamar === null || $kamar->gedung->unit_id === null || AksesUnit::boleh($actor, $kamar->gedung->unit_id);
    }
}
