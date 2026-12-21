<?php

namespace App\Actions\Cbt;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Jawaban;
use Illuminate\Validation\ValidationException;

/**
 * Guru menyetujui skor saran (kata kunci atau AI) menjadi skor resmi: satu jawaban, atau semua yang belum dinilai pada
 * jadwal/soal. Skor yang sudah diisi guru tidak pernah ditimpa. R1.
 */
final class TerimaSaran extends Action
{
    use PeriksaEsai;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Terima saran skor esai';
    }

    public function permission(): string
    {
        return 'ujian.koreksi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehKelolaUjian($actor, $this->ujian($input['ujian_id'] ?? null));
    }

    public function rules(array $input): array
    {
        return [
            'ujian_id' => ['required', 'integer', self::jadwalAda()],
            'jawaban_id' => ['sometimes', 'nullable', 'integer'],
            'soal_id' => ['sometimes', 'nullable', 'integer'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $jawaban = self::menunggu((int) $input['ujian_id'])->whereNotNull('skor_saran')
            ->when($input['jawaban_id'] ?? null, fn ($q, $id) => $q->whereKey($id))->when($input['soal_id'] ?? null, fn ($q, $id) => $q->where('soal_id', $id))->lockForUpdate()->get();

        if ($jawaban->isEmpty()) {
            throw ValidationException::withMessages(['ujian_id' => 'Tidak ada saran skor yang menunggu persetujuan.']);
        }

        $n = self::tulisSkor($actor, $jawaban, fn (Jawaban $j): float => (float) $j->skor_saran);

        return ActionResult::ok(data: ['jumlah' => $n], subject: $this->ujian($input['ujian_id']), before: [], after: ['saran_diterima' => $jawaban->pluck('skor', 'id')->all()], message: "{$n} saran skor diterima.");
    }
}
