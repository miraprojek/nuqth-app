<?php

namespace App\Actions\Akademik;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Jadwal;
use App\Models\Kelas;
use Illuminate\Validation\Rule;

/** Menghapus slot jadwal. Riwayat tetap ada di audit log. R2. */
final class HapusJadwal extends Action
{
    use CakupanUnit, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Hapus jadwal pelajaran';
    }

    public function permission(): string
    {
        return 'jadwal.delete';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $id = self::id($input, 'jadwal_id');
        $kelasId = $id === null ? null : Jadwal::query()->withoutGlobalScopes()->whereKey($id)->value('kelas_id');

        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Kelas::class, is_numeric($kelasId) ? (int) $kelasId : null);
    }

    public function rules(array $input): array
    {
        return ['jadwal_id' => ['required', 'integer', Rule::exists('jadwal', 'id')]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $jadwal = Jadwal::query()->withoutGlobalScopes()->findOrFail($input['jadwal_id']);
        $before = $this->nilaiModel($jadwal, Jadwal::KOLOM);
        $jadwal->delete();

        return ActionResult::ok(
            data: ['id' => $jadwal->id],
            subject: $jadwal,
            before: $before,
            after: [],
            message: 'Jadwal dihapus.',
        );
    }
}
