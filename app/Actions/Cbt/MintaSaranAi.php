<?php

namespace App\Actions\Cbt;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisSoal;
use App\Integrations\Ai\AiGateway;
use App\Integrations\Ai\KuotaAi;
use App\Jobs\SaranEsaiAiJob;
use App\Models\Jawaban;
use App\Support\Cbt\SkorCbt;
use Illuminate\Validation\ValidationException;

/**
 * Meminta saran skor AI untuk esai yang belum dinilai. Tiap jawaban menjadi satu pekerjaan antrean, dibatasi sisa kuota
 * harian guru dan dijarakkan mengikuti batas per menit. Hasilnya tetap saran sampai guru menyetujui. R1.
 */
final class MintaSaranAi extends Action
{
    use PeriksaEsai;

    public function __construct(private readonly AiGateway $gateway, private readonly KuotaAi $kuota) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Minta saran skor AI';
    }

    public function permission(): string
    {
        return 'ujian.koreksi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $actor->userId !== null && $this->bolehKelolaUjian($actor, $this->ujian($input['ujian_id'] ?? null));
    }

    public function rules(array $input): array
    {
        return ['ujian_id' => ['required', 'integer', self::jadwalAda()], 'soal_id' => ['sometimes', 'nullable', 'integer'], 'jawaban_id' => ['sometimes', 'nullable', 'integer']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        if (! $this->gateway->fiturAktif('esai')) {
            throw ValidationException::withMessages(['ujian_id' => 'Saran skor AI belum diaktifkan. Admin mengaturnya di halaman Pemakaian AI.']);
        }

        $jawaban = self::menunggu((int) $input['ujian_id'])->where(fn ($q) => $q->whereNull('sumber_saran')->orWhere('sumber_saran', '!=', 'ai'))
            ->when($input['soal_id'] ?? null, fn ($q, $id) => $q->where('soal_id', $id))->when($input['jawaban_id'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->orderBy('id')->get(['id', 'jawaban'])->filter(fn (Jawaban $j): bool => SkorCbt::terjawab(JenisSoal::Esai, $j->jawaban))->values();
        $sisa = $this->kuota->sisaHarian('esai', (int) $actor->userId);
        $proses = $sisa === null ? $jawaban : $jawaban->take($sisa);

        if ($proses->isEmpty()) {
            throw ValidationException::withMessages(['ujian_id' => $jawaban->isEmpty() ? 'Tidak ada jawaban yang menunggu saran AI.' : 'Kuota saran AI Anda hari ini sudah habis.']);
        }

        $laju = max(1, (int) pengaturan('ai.batas_per_menit', 10));
        $proses->each(fn (Jawaban $j, int $i) => SaranEsaiAiJob::dispatch($j->id, (int) $actor->userId)->delay(now()->addMinutes(intdiv($i, $laju)))->afterCommit());

        return ActionResult::ok(
            data: ['diantrekan' => $proses->count()],
            subject: $this->ujian($input['ujian_id']),
            before: [],
            after: ['saran_ai_diantrekan' => $proses->count()],
            warnings: $proses->count() < $jawaban->count() ? [($jawaban->count() - $proses->count()).' jawaban menunggu kuota besok.'] : [],
            message: "{$proses->count()} jawaban diantrekan. Saran muncul bertahap di halaman koreksi.",
        );
    }
}
