<?php

namespace App\Actions\Komunikasi\Bantuan;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusLayanan;
use App\Models\KbArtikel;
use App\Models\Tiket;

/** Pelapor menilai jawaban AI: membantu → tiket selesai + artikel KB dapat poin "membantu". R1. Input: tiket_id, membantu */
final class NilaiJawabanAi extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Nilai jawaban otomatis';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $pelapor = Tiket::query()->whereKey(self::id($input, 'tiket_id'))->value('pelapor_id');

        return $actor->userId !== null && $pelapor !== null && (int) $pelapor === $actor->userId;
    }

    public function rules(array $input): array
    {
        return ['tiket_id' => ['required', 'integer', 'exists:tiket,id'], 'membantu' => ['required', 'boolean']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $t = Tiket::query()->lockForUpdate()->findOrFail((int) $input['tiket_id']);

        if ($t->ai_membantu !== null) {
            return ActionResult::rejected('Jawaban otomatis sudah dinilai.');
        }

        $membantu = (bool) $input['membantu'];
        $t->forceFill(['ai_membantu' => $membantu] + ($membantu ? ['status' => StatusLayanan::Selesai, 'selesai_pada' => now()] : []))->save();

        if ($membantu && $t->kb_artikel_id !== null) {
            KbArtikel::query()->whereKey($t->kb_artikel_id)->increment('membantu');
        }

        return ActionResult::ok(data: ['id' => $t->id], subject: $t, before: ['ai_membantu' => null], after: ['ai_membantu' => $membantu],
            message: $membantu ? 'Terima kasih! Tiket ditandai selesai.' : 'Terima kasih, petugas akan membantu.');
    }
}
