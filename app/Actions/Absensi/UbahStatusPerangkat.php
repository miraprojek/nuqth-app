<?php

namespace App\Actions\Absensi;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\PerangkatAbsen;
use App\Support\AksesUnit;

/**
 * Nonaktifkan / aktifkan kembali perangkat absen (token ditolak selama nonaktif). R3.
 *
 * Input: perangkat_id, aktif (bool).
 */
final class UbahStatusPerangkat extends Action
{
    use MengubahModel;

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Ubah status perangkat absen';
    }

    public function permission(): string
    {
        return 'perangkat.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $p = PerangkatAbsen::query()->withoutGlobalScopes()->find(self::id($input, 'perangkat_id'));

        return parent::authorize($actor, $input) && ($p === null || ($p->unit_id === null ? AksesUnit::ids($actor) === null : AksesUnit::boleh($actor, $p->unit_id)));
    }

    public function rules(array $input): array
    {
        return [
            'perangkat_id' => ['required', 'integer', 'exists:perangkat_absen,id'],
            'aktif' => ['required', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $perangkat = PerangkatAbsen::query()->withoutGlobalScopes()->whereNull('deleted_at')->findOrFail((int) $input['perangkat_id']);
        [$before, $after] = $this->ubahModel($perangkat, ['aktif' => (bool) $input['aktif']]);

        if ($after === []) {
            return ActionResult::ok(data: ['id' => $perangkat->id], before: [], after: [], warnings: ['Tidak ada perubahan.'], message: 'Tidak ada perubahan.');
        }

        return ActionResult::ok(
            data: ['id' => $perangkat->id, 'aktif' => $perangkat->aktif],
            subject: $perangkat,
            before: $before,
            after: $after,
            message: $perangkat->aktif ? "{$perangkat->nama} diaktifkan." : "{$perangkat->nama} dinonaktifkan.",
        );
    }
}
