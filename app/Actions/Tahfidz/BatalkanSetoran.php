<?php

namespace App\Actions\Tahfidz;

use App\Actions\Action;
use App\Actions\Tahfidz\Concerns\MenghitungCapaian;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\SetoranHafalan;
use App\Support\AksesUnit;

/**
 * Membatalkan setoran yang salah input: alasan dicatat lalu baris di-soft-delete (tidak dihapus permanen)
 * dan capaian dihitung ulang. Penguji boleh membatalkan setorannya sendiri ≤ 7 hari; selebihnya butuh
 * `tahfidz.halaqah`. R2.
 *
 * Input: id, alasan.
 */
final class BatalkanSetoran extends Action
{
    use MenghitungCapaian;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Batalkan setoran hafalan';
    }

    public function permission(): string
    {
        return 'tahfidz.setoran';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if (! parent::authorize($actor, $input)) {
            return false;
        }

        $s = SetoranHafalan::query()->withoutGlobalScopes(['unit', 'kelas'])->find(self::id($input, 'id'));

        if ($s === null || $actor->isSystem()) {
            return true;
        }

        if (! AksesUnit::boleh($actor, $s->unit_id)) {
            return false;
        }

        return $actor->can('tahfidz.halaqah') || ($s->penguji_id === $actor->userId && $s->created_at?->greaterThanOrEqualTo(now()->subDays(7)));
    }

    public function rules(array $input): array
    {
        return [
            'id' => ['required', 'integer', 'exists:setoran_hafalan,id,deleted_at,NULL'],
            'alasan' => ['required', 'string', 'min:5', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $s = SetoranHafalan::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['id']);
        $s->forceFill(['alasan_batal' => trim((string) $input['alasan'])])->save();
        $s->delete();
        $capaian = $this->hitungUlangCapaian($s->santri_id);

        return ActionResult::ok(
            data: ['id' => $s->id, 'ayat_hafal' => $capaian->ayat_hafal],
            subject: $s,
            before: ['rentang' => $s->rentang(), 'lulus' => $s->lulus],
            after: ['dibatalkan' => true, 'alasan_batal' => $s->alasan_batal],
            message: 'Setoran dibatalkan; capaian dihitung ulang.',
        );
    }
}
