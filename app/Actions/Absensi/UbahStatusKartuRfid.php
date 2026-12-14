<?php

namespace App\Actions\Absensi;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusKartuRfid;
use App\Models\KartuRfid;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Blokir kartu hilang, nonaktifkan, atau aktifkan kembali kartu RFID. R2.
 *
 * Input: rfid_card_id, status, keterangan?.
 */
final class UbahStatusKartuRfid extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Ubah status kartu RFID';
    }

    public function permission(): string
    {
        return 'rfid.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $kartu = KartuRfid::query()->withoutGlobalScopes()->find(self::id($input, 'rfid_card_id'));

        return parent::authorize($actor, $input) && ($kartu?->unit_id === null || $this->bolehUnitTarget($actor, KartuRfid::class, $kartu->id));
    }

    public function rules(array $input): array
    {
        return [
            'rfid_card_id' => ['required', 'integer', 'exists:rfid_cards,id'],
            'status' => ['required', Rule::enum(StatusKartuRfid::class)],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $kartu = KartuRfid::query()->withoutGlobalScopes()->whereNull('deleted_at')->findOrFail((int) $input['rfid_card_id']);
        $status = StatusKartuRfid::from((string) $input['status']);

        if ($status === StatusKartuRfid::Aktif && $kartu->status !== StatusKartuRfid::Aktif) {
            $lain = KartuRfid::query()->withoutGlobalScopes()->whereNull('deleted_at')->whereKeyNot($kartu->id)
                ->where('pemilik_type', $kartu->pemilik_type->value)->where('pemilik_id', $kartu->pemilik_id)
                ->where('status', StatusKartuRfid::Aktif->value)->value('uid');

            if ($lain !== null) {
                throw ValidationException::withMessages(['status' => "Pemilik sudah punya kartu aktif lain ({$lain}). Nonaktifkan dulu kartu itu."]);
            }
        }

        $data = ['status' => $status];

        if (array_key_exists('keterangan', $input)) {
            $data['keterangan'] = ($input['keterangan'] ?? null) ?: null;
        }

        [$before, $after] = $this->ubahModel($kartu, $data);

        if ($after === []) {
            return ActionResult::ok(data: ['id' => $kartu->id], before: [], after: [], warnings: ['Tidak ada perubahan.'], message: 'Tidak ada perubahan.');
        }

        return ActionResult::ok(
            data: ['id' => $kartu->id, 'status' => $kartu->status->value],
            subject: $kartu,
            before: $before,
            after: $after,
            message: "Kartu {$kartu->uid}: {$kartu->status->getLabel()}.",
        );
    }
}
