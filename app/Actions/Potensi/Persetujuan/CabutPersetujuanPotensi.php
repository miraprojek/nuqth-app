<?php

namespace App\Actions\Potensi\Persetujuan;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\PotensiPersetujuan;
use App\Models\Santri;
use App\Support\Potensi\AksesPotensi;
use App\Support\Potensi\PersetujuanPotensi;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Cabut sebagian atau seluruh persetujuan. Hasil terkait disembunyikan, QR-nya dicabut, dan profil kembali DRAF; datanya tidak dihapus (D-194). R2. */
final class CabutPersetujuanPotensi extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Cabut persetujuan asesmen potensi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $santri = self::id($input, 'santri_id');

        return ! $actor->isAgent() && (($santri !== null && AksesPotensi::waliDari($actor, $santri))
            || ($actor->can('potensi.persetujuan') && $this->bolehUnitTarget($actor, Santri::class, $santri)));
    }

    public function rules(array $input): array
    {
        return [
            'santri_id' => ['required', 'integer', Rule::exists('santri', 'id')->whereNull('deleted_at')],
            'cakupan' => ['required', 'array', 'min:1'],
            'cakupan.*' => ['string', 'distinct', Rule::in(array_keys(PersetujuanPotensi::CAKUPAN))],
            'alasan' => ['required', 'string', 'min:5', 'max:200'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $santri = Santri::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($input['santri_id']);
        $lama = PersetujuanPotensi::berlaku($santri->id);
        $dicabut = array_values(array_intersect($lama->cakupan ?? [], $input['cakupan']));

        if ($lama === null || $dicabut === []) {
            throw ValidationException::withMessages(['cakupan' => 'Tidak ada persetujuan berlaku untuk pilihan ini.']);
        }

        $sisa = array_values(array_diff($lama->cakupan, $dicabut));
        $lama->update(['dicabut_at' => now(), 'alasan_cabut' => $input['alasan']]);

        if ($sisa !== []) {
            PotensiPersetujuan::query()->create([...$lama->only(['unit_id', 'santri_id', 'wali_user_id', 'disetujui', 'cara', 'bukti_path', 'disetujui_at']), 'cakupan' => $sisa]);
        }

        PersetujuanPotensi::tarik($santri->id, $dicabut, $actor->userId);

        return ActionResult::ok(data: ['cakupan' => $sisa], subject: $lama, before: ['cakupan' => $lama->cakupan], after: ['cakupan' => $sisa, 'alasan' => $input['alasan']],
            message: 'Persetujuan dicabut. Hasil terkait disembunyikan dan kode QR-nya tidak berlaku lagi.');
    }
}
