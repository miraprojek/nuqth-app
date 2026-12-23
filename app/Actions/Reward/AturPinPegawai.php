<?php

namespace App\Actions\Reward;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Pegawai;
use App\Models\PegawaiBelanja;
use App\Support\Koperasi\PinBelanja;

/**
 * Pegawai memasang atau mengganti PIN belanjanya sendiri (D-217). Penerima selalu pemilik akun; tidak ada masukan id pegawai. R1.
 *
 * Input: pin_baru, pin_baru_confirmation
 */
final class AturPinPegawai extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Atur PIN belanja pegawai';
    }

    public function feature(): string
    {
        return 'koperasi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $actor->agentTokenId === null && self::pegawai($actor) !== null;
    }

    public function rules(array $input): array
    {
        return ['pin_baru' => ['required', 'string', 'digits:6', 'confirmed']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $pegawai = self::pegawai($actor) ?? throw new \LogicException('Pegawai tidak ditemukan.');
        $sebelum = PinBelanja::status(PegawaiBelanja::query()->where('pegawai_id', $pegawai->id)->lockForUpdate()->first());
        $b = PinBelanja::pasang(PegawaiBelanja::query()->firstOrCreate(['pegawai_id' => $pegawai->id]), (string) $input['pin_baru'], $actor->userId);

        return ActionResult::ok(data: ['status_pin' => 'aktif'], subject: $b, before: ['status_pin' => $sebelum], after: ['status_pin' => 'aktif'], message: 'PIN belanja tersimpan.');
    }

    private static function pegawai(Actor $actor): ?Pegawai
    {
        return $actor->userId === null ? null : Pegawai::query()->withoutGlobalScopes(['unit'])->where('user_id', $actor->userId)->where('is_aktif', true)->first();
    }
}
