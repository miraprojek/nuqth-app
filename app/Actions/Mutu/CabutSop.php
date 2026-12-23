<?php

namespace App\Actions\Mutu;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusSop;
use App\Models\Sop;
use Illuminate\Validation\Rule;

/** Hentikan SOP yang berlaku dengan alasan; riwayat versi dan konfirmasinya tetap tersimpan (D-222). R2. */
final class CabutSop extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Cabut SOP';
    }

    public function permission(): string
    {
        return 'mutu.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Sop::class, self::id($input, 'sop_id'));
    }

    public function rules(array $input): array
    {
        return [
            'sop_id' => ['required', 'integer', Rule::exists('sop', 'id')->whereNull('deleted_at')],
            'alasan' => ['required', 'string', 'min:5', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $s = Sop::query()->lockForUpdate()->findOrFail((int) $input['sop_id']);

        if ($s->status !== StatusSop::Berlaku) {
            return ActionResult::rejected("SOP {$s->kode} tidak sedang berlaku.");
        }

        $s->update(['status' => StatusSop::Dicabut, 'alasan_cabut' => $input['alasan']]);

        return ActionResult::ok(data: ['id' => $s->id], subject: $s, before: ['status' => 'berlaku'], after: ['status' => 'dicabut', 'alasan' => $input['alasan']], message: "SOP {$s->kode} dicabut.");
    }
}
