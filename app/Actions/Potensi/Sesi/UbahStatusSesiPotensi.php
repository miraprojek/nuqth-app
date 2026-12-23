<?php

namespace App\Actions\Potensi\Sesi;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusSesiPotensi;
use App\Models\PotensiSesi;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Ubah status sesi satu arah: DRAFT → AKTIF → DITUTUP. R1. */
final class UbahStatusSesiPotensi extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Ubah status sesi potensi';
    }

    public function permission(): string
    {
        return 'potensi.sesi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, PotensiSesi::class, self::id($input, 'sesi_id'));
    }

    public function rules(array $input): array
    {
        return [
            'sesi_id' => ['required', 'integer', Rule::exists('potensi_sesi', 'id')->whereNull('deleted_at')],
            'status' => ['required', Rule::enum(StatusSesiPotensi::class)],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $sesi = PotensiSesi::query()->withoutGlobalScope('unit')->lockForUpdate()->findOrFail($input['sesi_id']);
        $baru = StatusSesiPotensi::from($input['status']);
        $lama = $sesi->status;

        if (! in_array([$lama, $baru], [[StatusSesiPotensi::Draft, StatusSesiPotensi::Aktif], [StatusSesiPotensi::Aktif, StatusSesiPotensi::Ditutup]], true)) {
            throw ValidationException::withMessages(['status' => "Sesi {$lama->getLabel()} tidak bisa diubah menjadi {$baru->getLabel()}."]);
        }

        if ($baru === StatusSesiPotensi::Aktif && $sesi->peserta()->isEmpty()) {
            throw ValidationException::withMessages(['status' => 'Kelas pada sesi ini belum memiliki '.istilah('santri').'.']);
        }

        $sesi->update(['status' => $baru]);

        return ActionResult::ok(data: ['sesi_id' => $sesi->id], subject: $sesi, before: ['status' => $lama->value], after: ['status' => $baru->value], message: "Sesi sekarang {$baru->getLabel()}.");
    }
}
