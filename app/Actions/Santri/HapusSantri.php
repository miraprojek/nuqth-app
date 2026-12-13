<?php

namespace App\Actions\Santri;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Santri;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Menghapus (soft delete) santri yang salah input. Santri yang sudah punya riwayat kelas
 * atau mutasi tidak dihapus: catat Mutasi keluar (data tidak pernah dihapus permanen). R3.
 */
final class HapusSantri extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Hapus '.mb_strtolower(istilah('santri'));
    }

    public function permission(): string
    {
        return 'santri.delete';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Santri::class, self::id($input, 'santri_id'));
    }

    public function rules(array $input): array
    {
        return [
            'santri_id' => ['required', 'integer', Rule::exists('santri', 'id')->whereNull('deleted_at')],
            'alasan' => ['required', 'string', 'min:5', 'max:500'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $santri = Santri::query()->withoutGlobalScopes()->findOrFail($input['santri_id']);

        if ($santri->riwayatKelas()->exists() || $santri->mutasi()->exists()) {
            throw ValidationException::withMessages([
                'santri_id' => 'Data sudah punya riwayat kelas/mutasi. Gunakan Mutasi keluar, bukan hapus.',
            ]);
        }

        $before = $this->nilaiModel($santri, ['nis', 'nama', 'unit_id', 'status']);
        $santri->wali()->detach();
        $santri->delete();

        return ActionResult::ok(
            data: ['id' => $santri->id],
            subject: $santri,
            before: $before,
            after: ['deleted_at' => now()->toDateTimeString(), 'alasan' => $input['alasan']],
            message: istilah('santri')." {$santri->nama} dihapus.",
        );
    }
}
