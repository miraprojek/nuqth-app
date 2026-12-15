<?php

namespace App\Actions\Absensi;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\JadwalPiket;

/** Menghapus (soft delete) satu jadwal piket. R1. */
final class HapusJadwalPiket extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Hapus jadwal piket';
    }

    public function permission(): string
    {
        return 'piket.update';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, JadwalPiket::class, self::id($input, 'jadwal_piket_id'));
    }

    public function rules(array $input): array
    {
        return ['jadwal_piket_id' => ['required', 'integer', 'exists:jadwal_piket,id,deleted_at,NULL']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $piket = JadwalPiket::query()->withoutGlobalScopes()->findOrFail((int) $input['jadwal_piket_id']);
        $before = $this->nilaiModel($piket, JadwalPiket::KOLOM);
        $piket->delete();

        return ActionResult::ok(data: ['id' => $piket->id], subject: $piket, before: $before, after: ['deleted' => true], message: 'Jadwal piket dihapus.');
    }
}
