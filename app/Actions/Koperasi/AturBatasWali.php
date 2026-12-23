<?php

namespace App\Actions\Koperasi;

use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Actions\Portal\KepemilikanPortal;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\BatasBelanja;
use App\Support\Keuangan\SaldoSantri;

/**
 * Wali menurunkan batas belanja harian anaknya dari Portal; yang berlaku angka terkecil antara batas pondok dan batas wali (D-210). R1.
 *
 * Input: santri_id, batas_wali (null = ikut pondok)
 */
final class AturBatasWali extends Action
{
    use KepemilikanPortal;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Atur batas belanja anak';
    }

    public function permission(): string
    {
        return 'koperasi.batas_wali';
    }

    public function feature(): string
    {
        return 'koperasi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->anakWali($actor, self::id($input, 'santri_id'));
    }

    public function rules(array $input): array
    {
        return ['santri_id' => ['required', 'integer', 'exists:santri,id'], 'batas_wali' => ['nullable', 'integer', 'min:1000', 'max:10000000']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $id = (int) $input['santri_id'];
        BatasBelanja::query()->firstOrCreate(['santri_id' => $id]);
        $b = BatasBelanja::query()->where('santri_id', $id)->lockForUpdate()->firstOrFail();
        $sebelum = $b->batas_wali;
        $baru = isset($input['batas_wali']) ? (int) $input['batas_wali'] : null;
        $b->forceFill(['batas_wali' => $baru, 'batas_wali_oleh' => $actor->userId, 'batas_wali_at' => now()])->save();
        $berlaku = SaldoSantri::batasHarian($id);

        return ActionResult::ok(data: ['batas_wali' => $baru, 'berlaku' => $berlaku], subject: $b, before: ['batas_wali' => $sebelum], after: ['batas_wali' => $baru],
            message: match (true) {
                $baru === null => 'Batas dari wali dihapus. Sekarang mengikuti batas pondok.',
                $berlaku < $baru => 'Batas tersimpan, tetapi batas pondok lebih rendah. Yang berlaku '.Rupiah::format($berlaku).' per hari.',
                default => 'Batas belanja '.Rupiah::format($baru).' per hari tersimpan.',
            });
    }
}
