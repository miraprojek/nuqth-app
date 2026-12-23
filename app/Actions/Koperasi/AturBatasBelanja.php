<?php

namespace App\Actions\Koperasi;

use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\BatasBelanja;
use App\Models\Santri;

/**
 * Batas belanja harian khusus seorang santri (menimpa bawaan pengaturan). batas_harian null = kembali ke bawaan;
 * 0 = tanpa batas. R1.
 *
 * Input: santri_id, batas_harian?, catatan?
 */
final class AturBatasBelanja extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Atur batas belanja harian';
    }

    public function permission(): string
    {
        return 'koperasi.kelola';
    }

    public function feature(): string
    {
        return 'koperasi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Santri::class, self::id($input, 'santri_id'));
    }

    public function rules(array $input): array
    {
        return [
            'santri_id' => ['required', 'integer', 'exists:santri,id'],
            'batas_harian' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $santriId = (int) $input['santri_id'];
        $lama = BatasBelanja::query()->where('santri_id', $santriId)->first();
        $sebelum = ['batas_harian' => $lama?->batas_harian];

        if (($input['batas_harian'] ?? null) === null) {
            // Baris dipertahankan: batas dari wali dan PIN belanja tersimpan di baris yang sama.
            $lama?->forceFill(['batas_harian' => null, 'catatan' => null])->save();

            return ActionResult::ok(data: ['batas_harian' => null], subject: $lama, before: $sebelum, after: ['batas_harian' => null], message: 'Batas belanja kembali ke bawaan pondok.');
        }

        $b = BatasBelanja::query()->updateOrCreate(['santri_id' => $santriId], ['batas_harian' => (int) $input['batas_harian'], 'catatan' => $input['catatan'] ?? null]);

        return ActionResult::ok(data: ['batas_harian' => $b->batas_harian], subject: $b, before: $sebelum, after: ['batas_harian' => $b->batas_harian],
            message: $b->batas_harian === 0 ? 'Belanja tanpa batas harian.' : 'Batas belanja harian '.Rupiah::format((int) $b->batas_harian).'.');
    }
}
