<?php

namespace App\Actions\Kurikulum;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\ProgramTmi;
use App\Models\Mapel;
use App\Models\Silabus;
use App\Models\SilabusPemetaan;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Materi yang dipakai kelas intensif pada satu semester (Tahap 12B, D-140), mis. 6 Int Sem 1 → Kelas V. R1.
 *
 * Input: mapel_id, tahun_ajaran, tingkat (1|3|6), semester, sumber[] = {silabus_id, semester_sumber? (null = semua), catatan?}.
 */
final class AturPemetaanSilabus extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Atur pemetaan silabus intensif';
    }

    public function permission(): string
    {
        return 'silabus.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Mapel::class, self::id($input, 'mapel_id'));
    }

    public function rules(array $input): array
    {
        return [
            'mapel_id' => ['required', 'integer', Rule::exists('mapel', 'id')->whereNull('deleted_at')],
            'tahun_ajaran' => ['required', 'regex:/^\d{4}\/\d{4}$/'],
            'tingkat' => ['required', 'integer', Rule::in(ProgramTmi::Intensif->tingkat())],
            'semester' => ['required', 'integer', 'in:1,2'],
            'sumber' => ['present', 'array', 'max:12'],
            'sumber.*.silabus_id' => ['required', 'integer'],
            'sumber.*.semester_sumber' => ['nullable', 'integer', 'in:1,2'],
            'sumber.*.catatan' => ['nullable', 'string', 'max:200'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $mapel = Mapel::query()->withoutGlobalScopes()->findOrFail($input['mapel_id']);
        $kunci = ['mapel_id' => $mapel->id, 'tahun_ajaran' => (string) $input['tahun_ajaran'], 'tingkat' => (int) $input['tingkat'], 'semester' => (int) $input['semester']];
        $sumber = array_values($input['sumber']);
        $sah = Silabus::query()->withoutGlobalScopes()->where('mapel_id', $mapel->id)->where('tahun_ajaran', $kunci['tahun_ajaran'])->pluck('id')->all();

        foreach ($sumber as $i => $s) {
            if (! in_array((int) $s['silabus_id'], $sah, true)) {
                throw ValidationException::withMessages(["sumber.{$i}.silabus_id" => "Silabus sumber harus milik {$mapel->nama} tahun ajaran {$kunci['tahun_ajaran']}."]);
            }
        }

        $before = $this->ringkas($kunci);
        SilabusPemetaan::query()->where($kunci)->delete();

        foreach ($sumber as $i => $s) {
            SilabusPemetaan::query()->create([...$kunci, 'silabus_id' => (int) $s['silabus_id'], 'semester_sumber' => $s['semester_sumber'] ?? null, 'urutan' => $i, 'catatan' => ($s['catatan'] ?? null) ?: null]);
        }

        $after = $this->ringkas($kunci);
        $sama = $before === $after;

        return ActionResult::ok(
            data: ['mapel_id' => $mapel->id],
            subject: $sama ? null : $mapel,
            before: $sama ? [] : [...$kunci, 'sumber' => $before],
            after: $sama ? [] : [...$kunci, 'sumber' => $after],
            warnings: $sama ? ['Tidak ada perubahan.'] : [],
            message: "Pemetaan {$mapel->nama} {$kunci['tingkat']} Int semester {$kunci['semester']} tersimpan.",
        );
    }

    /**
     * @param  array<string, int|string>  $kunci
     * @return list<string>
     */
    private function ringkas(array $kunci): array
    {
        $hasil = [];

        foreach (SilabusPemetaan::query()->with(['silabus' => fn ($q) => $q->withoutGlobalScopes()])->where($kunci)->orderBy('urutan')->get() as $p) {
            $hasil[] = $p->silabus->labelTingkat().' semester '.($p->semester_sumber ?? '1–2').($p->catatan === null ? '' : " ({$p->catatan})");
        }

        return $hasil;
    }
}
