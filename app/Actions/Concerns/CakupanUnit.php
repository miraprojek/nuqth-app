<?php

namespace App\Actions\Concerns;

use App\Agent\Actor;
use App\Support\AksesUnit;
use Illuminate\Database\Eloquent\Model;

/**
 * Pemeriksaan cakupan unit di authorize() (D-015): global scope bukan pengganti otorisasi.
 */
trait CakupanUnit
{
    /**
     * Baris target (dicari tanpa global scope) milik unit yang boleh diakses Actor.
     * Target tidak ditemukan → true, biar validasi `exists` yang menolak.
     *
     * @param  class-string<Model>  $model
     */
    protected function bolehUnitTarget(Actor $actor, string $model, ?int $id, string $kolom = 'unit_id'): bool
    {
        if ($id === null) {
            return true;
        }

        /** @var Model|null $row */
        $row = $model::query()->withoutGlobalScopes()->find($id);

        if ($row === null) {
            return true;
        }

        $unitId = $row->getAttribute($kolom);

        return AksesUnit::boleh($actor, is_numeric($unitId) ? (int) $unitId : null);
    }

    /**
     * Unit pada input (bila dikirim) boleh diakses Actor.
     *
     * @param  array<string, mixed>  $input
     */
    protected function bolehUnitInput(Actor $actor, array $input, string $key = 'unit_id'): bool
    {
        if (! array_key_exists($key, $input)) {
            return true;
        }

        $value = $input[$key];

        return AksesUnit::boleh($actor, is_numeric($value) ? (int) $value : null);
    }
}
