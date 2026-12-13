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
use App\Queries\BentrokJadwal;
use Illuminate\Validation\Rule;

/** Memindah slot jadwal (hari/jam/mapel/ruang) dengan deteksi bentrok. Kelas tetap. R2. */
final class UbahJadwal extends Action
{
    use AturanJadwal, CakupanUnit, MengubahModel;

    public function __construct(private readonly BentrokJadwal $bentrok) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Ubah jadwal pelajaran';
    }

    public function permission(): string
    {
        return 'jadwal.update';
    }

    public function prepare(array $input): array
    {
        $id = self::id($input, 'jadwal_id');
        $jadwal = $id === null ? null : Jadwal::query()->withoutGlobalScopes()->find($id);

        if ($jadwal !== null) {
            $input['kelas_id'] = $jadwal->kelas_id;
        }

        return $input;
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Kelas::class, self::id($input, 'kelas_id'));
    }

    public function rules(array $input): array
    {
        return [
            'jadwal_id' => ['required', 'integer', Rule::exists('jadwal', 'id')],
            ...$this->aturanJadwal(),
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $jadwal = Jadwal::query()->withoutGlobalScopes()->findOrFail($input['jadwal_id']);
        [$before, $after] = $this->ubahModel($jadwal, $this->siapkanJadwal($this->bentrok, $input, $jadwal->id));

        return ActionResult::ok(
            data: ['id' => $jadwal->id],
            subject: $after === [] ? null : $jadwal,
            before: $before,
            after: $after,
            warnings: $after === [] ? ['Tidak ada perubahan.'] : [],
        );
    }
}
