<?php

namespace App\Actions\Akun;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\TurProgres;
use App\Models\User;
use App\Support\Tur\RegistriTur;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Simpan progres Tur Panduan Interaktif pengguna sendiri (Fase 12, D-129): selesai / dilewati + langkah terakhir.
 * R1, hanya untuk diri sendiri; skenario harus tersedia bagi peran pengguna. Agent tidak memakai Action ini.
 *
 * Input: skenario, status (selesai|dilewati), langkah, versi?
 */
final class CatatProgresTur extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Catat progres tur interaktif';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $actor->userId !== null && ! $actor->isAgent();
    }

    public function rules(array $input): array
    {
        return [
            'skenario' => ['required', 'string', Rule::in(array_keys(RegistriTur::semua()))],
            'status' => ['required', Rule::in(['selesai', 'dilewati'])],
            'langkah' => ['required', 'integer', 'min:1', 'max:50'],
            'versi' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        // Skenario harus tersedia bagi peran pengguna (tidak bisa menandai tur peran lain).
        $user = User::query()->find($actor->userId);
        if (! $user instanceof User || ! array_key_exists($input['skenario'], RegistriTur::untuk($user))) {
            throw ValidationException::withMessages(['skenario' => 'Skenario tur tidak tersedia untuk akun Anda.']);
        }

        $lama = TurProgres::query()->where('user_id', $actor->userId)->where('skenario', $input['skenario'])->first();
        $progres = TurProgres::query()->updateOrCreate(
            ['user_id' => $actor->userId, 'skenario' => $input['skenario']],
            ['status' => $input['status'], 'langkah_terakhir' => (int) $input['langkah'], 'versi' => (int) ($input['versi'] ?? RegistriTur::VERSI)],
        );

        return ActionResult::ok(data: ['skenario' => $progres->skenario, 'status' => $progres->status], subject: $progres,
            before: $lama?->only(['status', 'langkah_terakhir']) ?? [], after: ['status' => $progres->status, 'langkah_terakhir' => $progres->langkah_terakhir]);
    }
}
