<?php

namespace App\Actions\Surat;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusLayanan;
use App\Models\Disposisi;
use App\Models\SuratMasuk;

/** Penerima disposisi melaporkan tindak lanjut (selesai). Semua disposisi selesai → surat selesai. R1. Input: disposisi_id, catatan */
final class TindakLanjutDisposisi extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Tindak lanjut disposisi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $kepada = Disposisi::query()->whereKey(self::id($input, 'disposisi_id'))->value('kepada_user_id');

        return $actor->userId !== null && ($kepada === null || (int) $kepada === $actor->userId || $actor->can('surat.disposisi'));
    }

    public function rules(array $input): array
    {
        return ['disposisi_id' => ['required', 'integer', 'exists:disposisi,id'], 'catatan' => ['required', 'string', 'max:500']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $d = Disposisi::query()->lockForUpdate()->findOrFail((int) $input['disposisi_id']);

        if ($d->status === StatusLayanan::Selesai) {
            return ActionResult::rejected('Disposisi ini sudah selesai.');
        }

        $d->forceFill(['status' => StatusLayanan::Selesai, 'catatan_tindak' => $input['catatan'], 'selesai_pada' => now()])->save();

        if (! Disposisi::query()->where('surat_masuk_id', $d->surat_masuk_id)->where('status', '!=', StatusLayanan::Selesai->value)->exists()) {
            SuratMasuk::query()->withoutGlobalScopes(['unit'])->whereKey($d->surat_masuk_id)->update(['status' => StatusLayanan::Selesai->value]);
        }

        return ActionResult::ok(data: ['id' => $d->id], subject: $d, before: ['status' => 'baru'], after: ['status' => 'selesai'], message: 'Tindak lanjut dicatat.');
    }
}
