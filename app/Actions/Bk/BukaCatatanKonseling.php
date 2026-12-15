<?php

namespace App\Actions\Bk;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Konseling;
use App\Support\AksesUnit;
use App\Support\Pembinaan\AksesPembinaan;

/**
 * Membuka isi catatan konseling yang terenkripsi (D-068). Hanya konselor & mudir; setiap pembukaan dicatat
 * di audit (tanpa isi catatan). R3: agent tidak pernah boleh membaca catatan konseling (SPEC §13.6
 * `bk_ringkasan_disiplin` "tanpa catatan konseling").
 *
 * Input: id. Hasil: data.catatan, data.tindak_lanjut (tidak masuk audit).
 */
final class BukaCatatanKonseling extends Action
{
    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Buka catatan konseling';
    }

    public function permission(): string
    {
        return 'konseling.catat';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if (! AksesPembinaan::bukaKonseling($actor)) {
            return false;
        }

        $k = Konseling::query()->withoutGlobalScopes(['unit', 'kelas'])->find(self::id($input, 'id'));

        return $k === null || AksesUnit::boleh($actor, $k->unit_id);
    }

    public function rules(array $input): array
    {
        return ['id' => ['required', 'integer', 'exists:konseling,id,deleted_at,NULL']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $k = Konseling::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['id']);

        return ActionResult::ok(
            data: ['id' => $k->id, 'catatan' => $k->catatan, 'tindak_lanjut' => $k->tindak_lanjut],
            subject: $k,
            before: [],
            after: ['dibuka' => true],
            message: 'Catatan konseling dibuka (tercatat di riwayat aktivitas).',
        );
    }
}
