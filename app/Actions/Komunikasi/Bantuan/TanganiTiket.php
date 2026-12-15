<?php

namespace App\Actions\Komunikasi\Bantuan;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusLayanan;
use App\Models\Tiket;
use Illuminate\Validation\Rule;

/**
 * Ubah penanganan tiket: tugaskan ke petugas, tandai selesai, tutup, atau buka kembali. Pelapor boleh menandai
 * selesai/menutup tiketnya sendiri. R1. Input: tiket_id, aksi (tugaskan|selesai|tutup|buka), petugas_id?
 */
final class TanganiTiket extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Tangani tiket';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if ($actor->can('tiket.tangani')) {
            return true;
        }

        $pelapor = Tiket::query()->whereKey(self::id($input, 'tiket_id'))->value('pelapor_id');

        return $actor->userId !== null && $pelapor !== null && (int) $pelapor === $actor->userId && in_array($input['aksi'] ?? null, ['selesai', 'tutup'], true);
    }

    public function rules(array $input): array
    {
        return [
            'tiket_id' => ['required', 'integer', 'exists:tiket,id'],
            'aksi' => ['required', Rule::in(['tugaskan', 'selesai', 'tutup', 'buka'])],
            'petugas_id' => [Rule::requiredIf(($input['aksi'] ?? null) === 'tugaskan'), 'nullable', 'integer', 'exists:users,id'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $t = Tiket::query()->lockForUpdate()->findOrFail((int) $input['tiket_id']);
        $sebelum = ['status' => $t->status->value, 'ditugaskan_ke' => $t->ditugaskan_ke];

        match ($input['aksi']) {
            'tugaskan' => $t->forceFill(['ditugaskan_ke' => (int) $input['petugas_id'], 'status' => StatusLayanan::Diproses]),
            'selesai' => $t->forceFill(['status' => StatusLayanan::Selesai, 'selesai_pada' => now()]),
            'tutup' => $t->forceFill(['status' => StatusLayanan::Ditutup, 'selesai_pada' => $t->selesai_pada ?? now()]),
            default => $t->forceFill(['status' => StatusLayanan::Diproses, 'selesai_pada' => null]),
        };
        $t->save();

        return ActionResult::ok(data: ['id' => $t->id], subject: $t, before: $sebelum, after: ['status' => $t->status->value, 'ditugaskan_ke' => $t->ditugaskan_ke],
            message: "Tiket {$t->nomor}: {$t->status->getLabel()}.");
    }
}
