<?php

namespace App\Actions\Akademik;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\TahunAjaran;
use Illuminate\Support\Arr;

/**
 * Mengubah nama/tanggal tahun ajaran yang belum ditutup. R2.
 */
final class UbahTahunAjaran extends Action
{
    use AturanTahunAjaran, MenargetkanTahunAjaran, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Ubah tahun ajaran';
    }

    public function permission(): string
    {
        return 'tahun_ajaran.update';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehAksesTahunAjaran($actor, $input);
    }

    public function rules(array $input): array
    {
        $id = is_numeric($input['tahun_ajaran_id'] ?? null) ? (int) $input['tahun_ajaran_id'] : null;
        $unitId = $id === null ? null : TahunAjaran::withoutGlobalScope('unit')->whereKey($id)->value('unit_id');

        $rules = [
            'tahun_ajaran_id' => ['required', 'integer', $this->aturanTahunAjaranId()],
            ...$this->aturanTahunAjaran(is_numeric($unitId) ? (int) $unitId : null, $id, false),
        ];

        // Semester diganti lewat GantiSemesterAktif (R3).
        unset($rules['semester_aktif']);

        return $rules;
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $ta = $this->tahunAjaranTerbuka($input);

        [$before, $after] = $this->ubahModel($ta, Arr::only($input, ['nama', 'mulai', 'selesai']));

        return ActionResult::ok(
            data: ['id' => $ta->id, 'changed' => array_keys($after)],
            subject: $after === [] ? null : $ta,
            before: $before,
            after: $after,
            warnings: $after === [] ? ['Tidak ada perubahan.'] : [],
        );
    }
}
