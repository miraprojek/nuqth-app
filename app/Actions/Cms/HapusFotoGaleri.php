<?php

namespace App\Actions\Cms;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\GaleriFoto;

/** Arsipkan (soft delete) satu foto pendukung galeri; berkas tetap disimpan. R1. Input: galeri_foto_id */
final class HapusFotoGaleri extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Arsipkan foto pendukung galeri';
    }

    public function permission(): string
    {
        return 'cms.kelola';
    }

    public function rules(array $input): array
    {
        return ['galeri_foto_id' => ['required', 'integer', 'exists:galeri_foto,id']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $f = GaleriFoto::query()->findOrFail((int) $input['galeri_foto_id']);
        $f->delete();

        return ActionResult::ok(data: ['id' => $f->id], subject: $f, before: ['arsip' => false], after: ['arsip' => true], message: 'Foto pendukung diarsipkan.');
    }
}
