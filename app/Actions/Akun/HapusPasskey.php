<?php

namespace App\Actions\Akun;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use Spatie\LaravelPasskeys\Models\Passkey;

/**
 * Hapus perangkat sidik jari/wajah milik sendiri (Tahap 12A). R2, pemilik akun saja. Kunci publik perangkat tidak
 * punya nilai arsip (bukan data santri/nilai/keuangan), jadi dihapus agar perangkat yang hilang tak bisa dipakai lagi.
 *
 * Input: passkey_id.
 */
final class HapusPasskey extends Action
{
    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Hapus perangkat sidik jari/wajah';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $actor->userId !== null && ! $actor->isAgent();
    }

    public function rules(array $input): array
    {
        return ['passkey_id' => ['required', 'integer']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $passkey = Passkey::query()->whereKey($input['passkey_id'])->where('authenticatable_id', $actor->userId)->first();

        if (! $passkey instanceof Passkey) {
            return ActionResult::rejected('Perangkat tidak ditemukan.');
        }

        $sebelum = ['nama' => $passkey->name];
        $passkey->delete();

        return ActionResult::ok(subject: $passkey, before: $sebelum, after: ['dihapus' => true], message: 'Perangkat dihapus.');
    }
}
