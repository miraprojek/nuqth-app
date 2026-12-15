<?php

namespace App\Actions\Santri\Bsan;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisKelamin;
use App\Models\SurveiAman;
use App\Models\SurveiAmanJawaban;
use App\Support\Pembinaan\SurveiRasaAman;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Santri mengisi survei rasa aman secara anonim lewat halaman publik (D-070). Tidak menyimpan identitas,
 * akun, maupun IP; hanya kelas (opsional) dan jenis kelamin untuk agregat. Tanpa izin khusus. R1.
 *
 * Input: kode, kelas_id?, jk?, jawaban{butir => 1–4}.
 */
final class IsiSurveiRasaAman extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Isi survei rasa aman';
    }

    public function prepare(array $input): array
    {
        if (isset($input['kode']) && is_string($input['kode'])) {
            $input['kode'] = strtoupper(trim($input['kode']));
        }

        return $input;
    }

    public function rules(array $input): array
    {
        $rules = [
            'kode' => ['required', 'string', 'size:8'],
            'kelas_id' => ['nullable', 'integer', 'exists:kelas,id,deleted_at,NULL'],
            'jk' => ['nullable', Rule::enum(JenisKelamin::class)],
            'jawaban' => ['required', 'array'],
        ];

        foreach (array_keys(SurveiRasaAman::BUTIR) as $k) {
            $rules["jawaban.{$k}"] = ['required', 'integer', 'between:1,4'];
        }

        return $rules;
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $survei = SurveiAman::query()->withoutGlobalScopes(['unit', 'kelas'])->where('kode', $input['kode'])->first();

        if ($survei === null || ! $survei->terbuka()) {
            throw ValidationException::withMessages(['kode' => 'Kode survei tidak dikenal atau survei sudah ditutup.']);
        }

        $jawaban = array_map('intval', array_intersect_key((array) $input['jawaban'], SurveiRasaAman::BUTIR));
        $nilai = SurveiRasaAman::nilai($jawaban);

        $baris = SurveiAmanJawaban::query()->create([
            'survei_aman_id' => $survei->id,
            'kelas_id' => $input['kelas_id'] ?? null,
            'jk' => $input['jk'] ?? null,
            'jawaban' => $jawaban,
            'skor' => $nilai['skor'],
            'merasa_tidak_aman' => $nilai['merasa_tidak_aman'],
        ]);

        return ActionResult::ok(
            data: ['terima_kasih' => true],
            subject: $survei,
            before: [],
            after: ['jawaban_id' => $baris->id],
            message: 'Terima kasih. Jawabanmu tersimpan tanpa nama.',
        );
    }
}
