<?php

namespace App\Actions\Surat;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\SifatSurat;
use App\Enums\StatusLayanan;
use App\Models\Disposisi;
use App\Models\SuratMasuk;
use App\Support\Masker;
use App\Support\Surat\AksesSurat;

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
        $d = Disposisi::query()->with('surat')->find(self::id($input, 'disposisi_id'));

        return $actor->userId !== null && ($d === null || $d->kepada_user_id === $actor->userId || ($actor->can('surat.disposisi') && AksesSurat::bacaMasuk($actor, $d->surat)));
    }

    public function rules(array $input): array
    {
        return ['disposisi_id' => ['required', 'integer', 'exists:disposisi,id'], 'catatan' => ['required', 'string', 'max:500']];
    }

    /** Catatan pada surat rahasia tidak ikut tertulis di audit. */
    public function auditInput(array $input): array
    {
        return Disposisi::query()->with('surat')->find(self::id($input, 'disposisi_id'))?->surat->sifat === SifatSurat::Rahasia ? [...$input, 'catatan' => Masker::HIDDEN] : $input;
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $d = Disposisi::query()->lockForUpdate()->findOrFail((int) $input['disposisi_id']);

        if ($d->status === StatusLayanan::Selesai) {
            return ActionResult::rejected('Disposisi ini sudah selesai.');
        }

        if ($d->turunan()->where('status', '!=', StatusLayanan::Selesai->value)->exists()) {
            return ActionResult::rejected('Masih ada terusan disposisi ini yang belum selesai.');
        }

        $sebelum = $d->status->value;
        $d->forceFill(['status' => StatusLayanan::Selesai, 'catatan_tindak' => $input['catatan'], 'selesai_pada' => now()])->save();

        if (! Disposisi::query()->where('surat_masuk_id', $d->surat_masuk_id)->where('status', '!=', StatusLayanan::Selesai->value)->exists()) {
            SuratMasuk::query()->withoutGlobalScopes(['unit'])->whereKey($d->surat_masuk_id)->update(['status' => StatusLayanan::Selesai->value]);
        }

        return ActionResult::ok(data: ['id' => $d->id], subject: $d, before: ['status' => $sebelum], after: ['status' => 'selesai'], message: 'Tindak lanjut dicatat.');
    }
}
