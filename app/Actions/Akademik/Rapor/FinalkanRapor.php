<?php

namespace App\Actions\Akademik\Rapor;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\Semester;
use App\Enums\StatusRapor;
use App\Models\Kelas;
use App\Models\PengaturanRapor;
use App\Models\Rapor;
use App\Queries\Akademik\DataRapor;
use App\Support\Akademik\AksesNilai;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Memfinalkan rapor satu kelas: semua mapel wajib sudah final, lalu isi rapor dibekukan (snapshot)
 * di rapor.data. Draf rapor dibuat otomatis untuk santri yang belum punya. R1.
 */
final class FinalkanRapor extends Action
{
    public function __construct(private readonly DataRapor $data) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Finalkan rapor kelas';
    }

    public function permission(): string
    {
        return 'rapor.wali_kelas';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $id = self::id($input, 'kelas_id');

        return parent::authorize($actor, $input)
            && AksesNilai::bolehKelas($actor, $id === null ? null : Kelas::query()->withoutGlobalScopes()->find($id));
    }

    public function rules(array $input): array
    {
        return [
            'kelas_id' => ['required', 'integer', Rule::exists('kelas', 'id')->whereNull('deleted_at')],
            'semester' => ['required', Rule::enum(Semester::class)],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $kelas = Kelas::query()->withoutGlobalScopes()->findOrFail($input['kelas_id']);
        $semester = Semester::from((int) $input['semester']);
        $rekap = $this->data->kelas($kelas, $semester);

        if ($rekap['mapel'] === []) {
            throw ValidationException::withMessages(['kelas_id' => 'Kelas belum memiliki mata pelajaran.']);
        }

        $belum = array_column(array_filter($rekap['mapel'], fn (array $m): bool => ! $m['final']), 'nama');

        if ($belum !== []) {
            throw ValidationException::withMessages(['kelas_id' => 'Nilai mapel berikut belum final: '.implode(', ', $belum).'.']);
        }

        $umumBelum = [];

        foreach ($rekap['santri'] as $s) {
            foreach ($s['umum'] as $u) {
                if (! $u['final']) {
                    $umumBelum[$u['nama'].' ('.$u['rombel'].')'] = true;
                }
            }
        }

        $template = PengaturanRapor::untukUnit($kelas->unit_id)->template;
        $jumlah = 0;

        foreach ($rekap['santri'] as $s) {
            $rapor = Rapor::query()->withoutGlobalScopes()->firstOrNew([
                'santri_id' => $s['santri_id'],
                'tahun_ajaran_id' => $kelas->tahun_ajaran_id,
                'semester' => $semester->value,
            ]);

            if ($rapor->exists && $rapor->terkunci()) {
                continue;
            }

            $rapor->fill([
                'kelas_id' => $kelas->id,
                'unit_id' => $kelas->unit_id,
                'template' => $template,
                'status' => StatusRapor::Final,
                'data' => $this->data->snapshot($rekap, $s['santri_id']),
                'difinalkan_oleh' => $actor->userId,
                'difinalkan_pada' => now(),
            ])->save();
            $jumlah++;
        }

        if ($jumlah === 0) {
            return ActionResult::ok(data: ['difinalkan' => 0], before: [], after: [], warnings: ['Semua rapor kelas ini sudah final.']);
        }

        return ActionResult::ok(
            data: ['difinalkan' => $jumlah],
            subject: $kelas,
            before: ['status' => StatusRapor::Draft->value],
            after: ['status' => StatusRapor::Final->value, 'semester' => $semester->value, 'jumlah' => $jumlah],
            warnings: $umumBelum === [] ? [] : ['Mapel umum berikut belum final di rombel formal dan dibekukan apa adanya: '.implode(', ', array_keys($umumBelum)).'.'],
            message: "{$jumlah} rapor kelas {$kelas->nama} difinalkan.",
        );
    }
}
