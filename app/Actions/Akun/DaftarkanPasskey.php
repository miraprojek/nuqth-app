<?php

namespace App\Actions\Akun;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Spatie\LaravelPasskeys\Actions\StorePasskeyAction;
use Throwable;

/**
 * Daftarkan perangkat sidik jari/wajah (passkey) untuk akun sendiri (Tahap 12A, D-133). R2, pemilik akun saja.
 * Respons WebAuthn diverifikasi terhadap opsi yang disimpan server (tantangan sekali pakai). Maks 10 perangkat.
 *
 * Input: nama, token_passkey (respons WebAuthn JSON), token_opsi (opsi dari sesi), host.
 */
final class DaftarkanPasskey extends Action
{
    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Daftarkan perangkat sidik jari/wajah';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $actor->userId !== null && ! $actor->isAgent();
    }

    public function rules(array $input): array
    {
        return [
            'nama' => ['required', 'string', 'max:60'],
            'token_passkey' => ['required', 'string', 'max:20000'],
            'token_opsi' => ['required', 'string', 'max:20000'],
            'host' => ['required', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $user = User::query()->findOrFail($actor->userId);

        if ($user->passkeys()->count() >= 10) {
            throw ValidationException::withMessages(['nama' => 'Maksimal 10 perangkat. Hapus perangkat lama terlebih dahulu.']);
        }

        try {
            $passkey = app(StorePasskeyAction::class)->execute($user, $input['token_passkey'], $input['token_opsi'], $input['host'], ['name' => $input['nama']]);
        } catch (Throwable) {
            throw ValidationException::withMessages(['nama' => 'Perangkat tidak dapat diverifikasi. Coba lagi dan pastikan sidik jari/wajah/PIN perangkat aktif.']);
        }

        return ActionResult::ok(data: ['id' => $passkey->id], subject: $passkey, after: ['nama' => $input['nama']], message: 'Perangkat sidik jari/wajah terdaftar.');
    }
}
