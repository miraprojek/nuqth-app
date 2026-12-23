<?php

namespace App\Actions\Potensi\Sesi;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusDokumenVerifikasi;
use App\Enums\StatusLembarPotensi;
use App\Models\PotensiLembar;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Reset lembar satu peserta agar bisa mengisi ulang. Lembar dan hasil lama tetap tersimpan (soft delete) dan QR-nya dicabut. R2. */
final class ResetLembarPeserta extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Reset lembar peserta';
    }

    public function permission(): string
    {
        return 'potensi.sesi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, PotensiLembar::class, self::id($input, 'lembar_id'));
    }

    public function rules(array $input): array
    {
        return [
            'lembar_id' => ['required', 'integer', Rule::exists('potensi_lembar', 'id')->whereNull('deleted_at')],
            'alasan' => ['required', 'string', 'min:5', 'max:200'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $lembar = PotensiLembar::query()->withoutGlobalScope('unit')->lockForUpdate()->findOrFail($input['lembar_id']);

        if ($lembar->status === StatusLembarPotensi::Direset) {
            throw ValidationException::withMessages(['lembar_id' => 'Lembar ini sudah direset.']);
        }

        $lama = $lembar->status;
        $hasil = $lembar->hasil;
        $lembar->update(['status' => StatusLembarPotensi::Direset, 'slot' => null]);

        if ($hasil !== null) {
            $hasil->verifikasi?->update([
                'status' => StatusDokumenVerifikasi::Dicabut, 'dicabut_at' => now(), 'dicabut_oleh' => $actor->userId, 'alasan_cabut' => 'Lembar direset: '.$input['alasan'],
            ]);
            $hasil->delete();
        }

        return ActionResult::ok(data: ['lembar_id' => $lembar->id], subject: $lembar, before: ['status' => $lama->value], after: ['status' => $lembar->status->value, 'alasan' => $input['alasan']],
            message: 'Lembar direset. Peserta bisa mengisi ulang selama sesi masih aktif.');
    }
}
