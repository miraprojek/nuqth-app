<?php

namespace App\Actions\Akademik\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusPeserta;
use App\Models\Jawaban;
use App\Models\Ujian;
use App\Models\UjianPeserta;
use App\Models\UjianSoal;
use App\Support\Akademik\PenilaiPeserta;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Ustadz memberi skor jawaban esai (0..bobot) + umpan balik; nilai peserta dihitung ulang. R1. */
final class KoreksiJawaban extends Action
{
    use AksesUjian;

    public function __construct(private readonly PenilaiPeserta $penilai) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Koreksi jawaban esai';
    }

    public function permission(): string
    {
        return 'ujian.koreksi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $jawaban = is_numeric($input['jawaban_id'] ?? null) ? Jawaban::query()->find((int) $input['jawaban_id']) : null;
        $peserta = $jawaban === null ? null : UjianPeserta::query()->find($jawaban->ujian_peserta_id);

        return parent::authorize($actor, $input) && $this->bolehKelolaUjian($actor, $peserta === null ? null : Ujian::query()->withoutGlobalScopes()->find($peserta->ujian_id));
    }

    public function rules(array $input): array
    {
        return [
            'jawaban_id' => ['required', 'integer', Rule::exists('jawaban', 'id')->whereNull('skor_maks')],
            'skor' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'umpan_balik' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $jawaban = Jawaban::query()->findOrFail($input['jawaban_id']);
        $peserta = UjianPeserta::query()->findOrFail($jawaban->ujian_peserta_id);

        if ($peserta->status !== StatusPeserta::Selesai) {
            throw ValidationException::withMessages(['jawaban_id' => 'Peserta belum selesai mengerjakan.']);
        }

        if ($peserta->dikirim_ke_nilai_pada !== null) {
            throw ValidationException::withMessages(['jawaban_id' => 'Nilai ujian sudah dikirim ke lembar nilai.']);
        }

        $bobot = (int) UjianSoal::query()->where('ujian_id', $peserta->ujian_id)->where('soal_id', $jawaban->soal_id)->value('bobot');

        if ((float) $input['skor'] > $bobot) {
            throw ValidationException::withMessages(['skor' => "Skor maksimal soal ini {$bobot}."]);
        }

        $lama = $jawaban->skor === null ? null : (float) $jawaban->skor;
        $jawaban->fill([
            'skor' => round((float) $input['skor'], 2),
            'is_benar' => (float) $input['skor'] >= $bobot,
            'umpan_balik' => $input['umpan_balik'] ?? null,
            'dikoreksi_oleh' => $actor->userId,
            'dikoreksi_pada' => now(),
        ])->save();
        $this->penilai->hitung($peserta);

        return ActionResult::ok(
            data: ['nilai' => (float) $peserta->nilai, 'perlu_koreksi' => $peserta->perlu_koreksi],
            subject: $jawaban,
            before: ['skor' => $lama],
            after: ['skor' => (float) $jawaban->skor, 'nilai_peserta' => (float) $peserta->nilai],
            message: 'Koreksi disimpan.',
        );
    }
}
