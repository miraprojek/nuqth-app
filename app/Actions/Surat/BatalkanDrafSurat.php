<?php

namespace App\Actions\Surat;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusLayanan;
use App\Support\Surat\AksesSurat;

/** Batalkan draf surat resmi yang tidak jadi dipakai; belum bernomor, jadi urutan nomor tidak berlubang. R1. Input: surat_keluar_id */
final class BatalkanDrafSurat extends Action
{
    use MengelolaSuratResmi;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Batalkan draf surat resmi';
    }

    public function permission(): string
    {
        return 'surat_resmi.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $s = self::surat(self::id($input, 'surat_keluar_id'));

        return parent::authorize($actor, $input) && ($s === null || AksesSurat::kelola($actor, $s->unit_id));
    }

    public function rules(array $input): array
    {
        return ['surat_keluar_id' => self::aturanId()];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $s = self::kunci((int) $input['surat_keluar_id']);

        if ($s->status !== StatusLayanan::Draf) {
            return ActionResult::rejected('Hanya draf yang bisa dibatalkan.');
        }

        $s->forceFill(['status' => StatusLayanan::Dibatalkan, 'dibatalkan_pada' => now(), 'kunci_spa' => null])->save();

        return ActionResult::ok(data: ['id' => $s->id], subject: $s, before: ['status' => 'draf'], after: ['status' => 'dibatalkan'], message: 'Draf dibatalkan.');
    }
}
