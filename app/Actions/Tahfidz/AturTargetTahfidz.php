<?php

namespace App\Actions\Tahfidz;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Kelas;
use App\Models\Santri;
use App\Models\TahfidzTarget;
use App\Support\AksesUnit;
use App\Support\Pembinaan\AksesPembinaan;
use App\Support\Pembinaan\PoinDisiplin;
use Illuminate\Validation\ValidationException;

/**
 * Menetapkan target hafalan (daftar juz + tenggat) untuk satu santri atau satu kelas pada tahun ajaran
 * aktif. Target santri mengalahkan target kelas. Menyimpan ulang = memperbarui. R1.
 *
 * Input: santri_id | kelas_id, juz[] (1–30), mulai, target_selesai, keterangan?.
 */
final class AturTargetTahfidz extends Action
{
    use MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Atur target tahfidz';
    }

    public function permission(): string
    {
        return 'tahfidz.target';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if (! parent::authorize($actor, $input)) {
            return false;
        }

        $kelas = Kelas::query()->withoutGlobalScopes(['unit', 'kelas'])->find(self::id($input, 'kelas_id'));

        return AksesPembinaan::santri($actor, self::id($input, 'santri_id')) && ($kelas === null || AksesUnit::boleh($actor, $kelas->unit_id));
    }

    public function rules(array $input): array
    {
        return [
            'santri_id' => ['nullable', 'required_without:kelas_id', 'prohibits:kelas_id', 'integer', 'exists:santri,id,deleted_at,NULL'],
            'kelas_id' => ['nullable', 'required_without:santri_id', 'integer', 'exists:kelas,id,deleted_at,NULL'],
            'juz' => ['required', 'array', 'min:1', 'max:30'],
            'juz.*' => ['integer', 'between:1,30', 'distinct'],
            'mulai' => ['required', 'date'],
            'target_selesai' => ['required', 'date', 'after:mulai'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        if (isset($input['santri_id'])) {
            $santri = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['santri_id']);
            $unit = $santri->unit_id;
            $kunci = ['santri_id' => $santri->id, 'kelas_id' => null];
            $nama = $santri->nama;
        } else {
            $kelas = Kelas::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['kelas_id']);
            $unit = $kelas->unit_id;
            $kunci = ['santri_id' => null, 'kelas_id' => $kelas->id];
            $nama = 'kelas '.$kelas->nama;
        }

        $ta = PoinDisiplin::tahunAjaranAktif($unit) ?? throw ValidationException::withMessages(['juz' => 'Unit belum punya tahun ajaran aktif.']);
        $juz = array_map('intval', (array) $input['juz']);
        sort($juz);

        $target = TahfidzTarget::query()->withoutGlobalScopes(['unit', 'kelas'])->firstOrNew(['tahun_ajaran_id' => $ta, ...$kunci]);
        $baru = ! $target->exists;
        [$before, $after] = $this->ubahModel($target, [
            'unit_id' => $unit,
            'juz' => $juz,
            'mulai' => $input['mulai'],
            'target_selesai' => $input['target_selesai'],
            'keterangan' => ($input['keterangan'] ?? null) ?: null,
        ]);

        if ($baru && $after === []) {
            $target->save();
        }

        return ActionResult::ok(
            data: ['id' => $target->id],
            subject: $target,
            before: $before,
            after: $after,
            message: "Target {$nama}: {$target->labelJuz()}.",
        );
    }
}
