<?php

namespace App\Actions\Cbt;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisSoal;
use App\Models\Jawaban;
use App\Support\Cbt\SkorCbt;

/** Esai yang tidak dijawab langsung diberi skor 0 (docs/referensi/cbt-an-naba.md §8 `koreksi.autoKosong`). R1. */
final class NolkanEsaiKosong extends Action
{
    use PeriksaEsai;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Nolkan esai kosong';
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
        return ['ujian_id' => ['required', 'integer', self::jadwalAda()]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $kosong = self::menunggu((int) $input['ujian_id'])->lockForUpdate()->get()->reject(fn (Jawaban $j): bool => SkorCbt::terjawab(JenisSoal::Esai, $j->jawaban));
        $n = self::tulisSkor($actor, $kosong, fn (): float => 0.0);

        return ActionResult::ok(
            data: ['jumlah' => $n],
            subject: $this->ujian($input['ujian_id']),
            before: [],
            after: ['dinolkan' => $kosong->modelKeys()],
            message: $n === 0 ? 'Tidak ada esai kosong yang menunggu.' : "{$n} esai kosong diberi skor 0.",
        );
    }
}
