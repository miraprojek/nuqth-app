<?php

namespace App\Actions\Tahfidz;

use App\Actions\Action;
use App\Actions\Tahfidz\Concerns\MenghitungCapaian;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Santri;
use App\Support\AksesUnit;
use Illuminate\Support\Facades\DB;

/**
 * Menyusun ulang ringkasan capaian 30 juz dari riwayat setoran (perawatan data, mis. setelah impor). R1.
 *
 * Input: santri_ids[]? (kosong = semua santri yang punya setoran di unit yang boleh diakses).
 */
final class HitungUlangCapaianTahfidz extends Action
{
    use MenghitungCapaian;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Hitung ulang capaian tahfidz';
    }

    public function permission(): string
    {
        return 'tahfidz.halaqah';
    }

    public function rules(array $input): array
    {
        return [
            'santri_ids' => ['nullable', 'array', 'max:2000'],
            'santri_ids.*' => ['integer'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $ids = isset($input['santri_ids']) && $input['santri_ids'] !== []
            ? array_map('intval', (array) $input['santri_ids'])
            : DB::table('setoran_hafalan')->distinct()->pluck('santri_id')->map(fn ($id): int => (int) $id)->all();

        $boleh = Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->whereKey($ids)->get(['id', 'unit_id'])
            ->filter(fn (Santri $s): bool => AksesUnit::boleh($actor, $s->unit_id))->pluck('id')->all();

        foreach ($boleh as $id) {
            $this->hitungUlangCapaian((int) $id);
        }

        return ActionResult::ok(
            data: ['jumlah' => count($boleh)],
            before: [],
            after: ['jumlah_santri' => count($boleh)],
            message: count($boleh).' capaian '.mb_strtolower(istilah('santri')).' dihitung ulang.',
        );
    }
}
