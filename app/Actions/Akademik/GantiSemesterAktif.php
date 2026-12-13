<?php

namespace App\Actions\Akademik;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\Semester;
use Illuminate\Validation\Rule;

/**
 * Mengganti semester aktif (ganjil/genap) sebuah tahun ajaran. R3.
 */
final class GantiSemesterAktif extends Action
{
    use MenargetkanTahunAjaran;

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Ganti semester aktif';
    }

    public function permission(): string
    {
        return 'tahun_ajaran.aktifkan';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehAksesTahunAjaran($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'tahun_ajaran_id' => ['required', 'integer', $this->aturanTahunAjaranId()],
            'semester_aktif' => ['required', Rule::enum(Semester::class)],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $ta = $this->tahunAjaranTerbuka($input);
        $baru = Semester::from((int) $input['semester_aktif']);
        $lama = $ta->semester_aktif;

        if ($lama === $baru) {
            return ActionResult::ok(data: ['id' => $ta->id], before: [], after: [], warnings: ['Tidak ada perubahan.']);
        }

        $ta->update(['semester_aktif' => $baru]);

        return ActionResult::ok(
            data: ['id' => $ta->id],
            subject: $ta,
            before: ['semester_aktif' => $lama->value],
            after: ['semester_aktif' => $baru->value],
            message: "Semester aktif {$ta->nama} sekarang {$baru->getLabel()}.",
        );
    }
}
