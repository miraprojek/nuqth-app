<?php

namespace App\Actions\Absensi;

use App\Actions\Absensi\Concerns\RahasiaPerangkat;
use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\PerangkatAbsen;
use App\Support\AksesUnit;

/**
 * Buat token baru (pembaca RFID) atau tautan aktivasi baru (kiosk); kredensial lama langsung tidak berlaku. R3.
 *
 * Input: perangkat_id.
 */
final class PutarTokenPerangkat extends Action
{
    use CakupanUnit, RahasiaPerangkat;

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Putar token perangkat absen';
    }

    public function permission(): string
    {
        return 'perangkat.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $p = PerangkatAbsen::query()->withoutGlobalScopes()->find(self::id($input, 'perangkat_id'));

        return parent::authorize($actor, $input) && ($p === null || ($p->unit_id === null ? AksesUnit::ids($actor) === null : AksesUnit::boleh($actor, $p->unit_id)));
    }

    public function rules(array $input): array
    {
        return ['perangkat_id' => ['required', 'integer', 'exists:perangkat_absen,id']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $perangkat = PerangkatAbsen::query()->withoutGlobalScopes()->whereNull('deleted_at')->findOrFail((int) $input['perangkat_id']);
        $rahasia = $this->rahasiaBaru($perangkat->jenis);
        $perangkat->fill($rahasia['nilai'])->save();

        return ActionResult::ok(
            data: ['id' => $perangkat->id, ...$rahasia['rahasia']],
            subject: $perangkat,
            before: ['kredensial' => 'lama'],
            after: ['kredensial' => 'diganti'],
            message: "Kredensial {$perangkat->nama} diganti. Kredensial lama tidak berlaku lagi.",
        );
    }
}
