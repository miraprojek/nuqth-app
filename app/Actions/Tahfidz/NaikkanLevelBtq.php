<?php

namespace App\Actions\Tahfidz;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\BtqLevel;
use App\Models\BtqSantri;
use App\Models\Santri;
use App\Support\AksesUnit;
use Illuminate\Validation\ValidationException;

/**
 * Menetapkan/menaikkan level BTQ santri (riwayat: level lama ditutup, level baru dibuka). R1.
 *
 * Input: btq_level_id, santri_ids[] (≤ 60), tanggal, nilai_kenaikan?, catatan?.
 */
final class NaikkanLevelBtq extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Naikkan level BTQ';
    }

    public function permission(): string
    {
        return 'tahfidz.btq';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if (! parent::authorize($actor, $input)) {
            return false;
        }

        $ids = array_filter((array) ($input['santri_ids'] ?? []), 'is_numeric');

        return Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->whereKey($ids)->pluck('unit_id')->unique()
            ->every(fn (mixed $u): bool => AksesUnit::boleh($actor, (int) $u));
    }

    public function rules(array $input): array
    {
        return [
            'btq_level_id' => ['required', 'integer', 'exists:btq_level,id,deleted_at,NULL'],
            'santri_ids' => ['required', 'array', 'min:1', 'max:60'],
            'santri_ids.*' => ['integer', 'distinct', 'exists:santri,id,deleted_at,NULL'],
            'tanggal' => ['required', 'date', 'before_or_equal:today'],
            'nilai_kenaikan' => ['nullable', 'integer', 'between:0,100'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $level = BtqLevel::query()->withoutGlobalScopes(['unit', 'kelas'])->findOrFail((int) $input['btq_level_id']);
        $ids = array_map('intval', (array) $input['santri_ids']);

        if ($level->unit_id !== null) {
            $lain = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->whereKey($ids)->where('unit_id', '!=', $level->unit_id)->count();

            if ($lain > 0) {
                throw ValidationException::withMessages(['btq_level_id' => 'Level ini khusus unit lain.']);
            }
        }

        $sama = BtqSantri::query()->whereIn('santri_id', $ids)->whereNull('selesai')->where('btq_level_id', $level->id)->pluck('santri_id')->all();
        $proses = array_values(array_diff($ids, array_map('intval', $sama)));

        BtqSantri::query()->whereIn('santri_id', $proses)->whereNull('selesai')
            ->update(['selesai' => $input['tanggal'], 'updated_by' => $actor->userId]);

        foreach ($proses as $id) {
            BtqSantri::query()->create([
                'santri_id' => $id,
                'btq_level_id' => $level->id,
                'mulai' => $input['tanggal'],
                'nilai_kenaikan' => $input['nilai_kenaikan'] ?? null,
                'penguji_id' => $actor->userId,
                'catatan' => ($input['catatan'] ?? null) ?: null,
            ]);
        }

        return ActionResult::ok(
            data: ['diproses' => count($proses), 'sudah_di_level' => count($sama)],
            subject: $level,
            before: [],
            after: ['btq_level_id' => $level->id, 'santri_ids' => $proses],
            message: count($proses).' '.mb_strtolower(istilah('santri'))." kini di {$level->nama}.",
        );
    }
}
