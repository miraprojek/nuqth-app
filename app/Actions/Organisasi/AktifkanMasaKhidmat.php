<?php

namespace App\Actions\Organisasi;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusMasaKhidmat;
use App\Models\MasaKhidmat;
use Illuminate\Validation\Rule;

/** Aktifkan masa khidmat; masa aktif sebelumnya di unit atau pondok yang sama ditutup, susunan pengurusnya tetap tersimpan (D-220). R2. */
final class AktifkanMasaKhidmat extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Aktifkan masa khidmat';
    }

    public function permission(): string
    {
        return 'organisasi.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, MasaKhidmat::class, self::id($input, 'masa_khidmat_id'));
    }

    public function rules(array $input): array
    {
        return ['masa_khidmat_id' => ['required', 'integer', Rule::exists('masa_khidmat', 'id')->whereNull('deleted_at')]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $unit = MasaKhidmat::query()->findOrFail((int) $input['masa_khidmat_id'])->unit_id;
        $semua = MasaKhidmat::query()->where('unit_id', $unit)->orderBy('id')->lockForUpdate()->get();
        $m = $semua->firstOrFail('id', (int) $input['masa_khidmat_id']);

        if ($m->status === StatusMasaKhidmat::Aktif) {
            return ActionResult::rejected("Masa khidmat {$m->nama} sudah aktif.");
        }

        $lama = $semua->firstWhere('status', StatusMasaKhidmat::Aktif);
        $lama?->update(['status' => StatusMasaKhidmat::Selesai]);
        $sebelum = $m->status->value;
        $m->update(['status' => StatusMasaKhidmat::Aktif]);

        return ActionResult::ok(data: ['id' => $m->id], subject: $m, before: ['status' => $sebelum, 'masa_aktif' => $lama?->nama], after: ['status' => 'aktif', 'masa_aktif' => $m->nama],
            message: "Masa khidmat {$m->nama} aktif.".($lama === null ? '' : " Masa {$lama->nama} ditutup."));
    }
}
