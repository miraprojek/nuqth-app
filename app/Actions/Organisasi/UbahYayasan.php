<?php

namespace App\Actions\Organisasi;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Yayasan;
use App\Support\Telepon;

/**
 * Mengubah identitas yayasan (SPEC §6.15, §7.1). R3: tidak untuk AI agent.
 */
final class UbahYayasan extends Action
{
    use MengubahModel;

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Ubah identitas yayasan';
    }

    public function permission(): string
    {
        return 'pengaturan.update';
    }

    public function prepare(array $input): array
    {
        if (array_key_exists('telepon', $input)) {
            $input['telepon'] = Telepon::untukValidasi($input['telepon']);
        }

        return $input;
    }

    public function rules(array $input): array
    {
        return [
            'nama' => ['sometimes', 'nullable', 'string', 'max:150'],
            'npwp' => ['sometimes', 'nullable', 'string', 'max:30', 'regex:/^[0-9.\-]+$/'],
            'nomor_sk' => ['sometimes', 'nullable', 'string', 'max:100'],
            'alamat' => ['sometimes', 'nullable', 'string', 'max:500'],
            'telepon' => ['sometimes', 'nullable', 'string', 'regex:'.Telepon::POLA],
            'email' => ['sometimes', 'nullable', 'email', 'max:150'],
            'logo' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $yayasan = Yayasan::current();

        [$before, $after] = $this->ubahModel($yayasan, $input);

        return ActionResult::ok(
            data: ['changed' => array_keys($after)],
            subject: $after === [] ? null : $yayasan,
            before: $before,
            after: $after,
            warnings: $after === [] ? ['Tidak ada perubahan.'] : [],
        );
    }
}
