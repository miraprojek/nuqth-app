<?php

namespace App\Actions\Cms;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\GaleriPondok;

/**
 * Arsipkan (soft delete) atau pulihkan entri galeri. Data & berkas tidak dihapus permanen; beranda publik otomatis
 * jatuh ke konten cadangan bila slot kosong. R1. Input: galeri_pondok_id, pulihkan?
 */
final class ArsipkanGaleri extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Arsipkan galeri pondok';
    }

    public function permission(): string
    {
        return 'cms.kelola';
    }

    public function rules(array $input): array
    {
        return [
            'galeri_pondok_id' => ['required', 'integer', 'exists:galeri_pondok,id'],
            'pulihkan' => ['nullable', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $g = GaleriPondok::withTrashed()->findOrFail((int) $input['galeri_pondok_id']);
        $pulihkan = (bool) ($input['pulihkan'] ?? false);
        $pulihkan ? $g->restore() : $g->delete();

        return ActionResult::ok(data: ['id' => $g->id], subject: $g, before: ['arsip' => $pulihkan], after: ['arsip' => ! $pulihkan],
            message: $pulihkan ? 'Galeri dipulihkan.' : 'Galeri diarsipkan.');
    }
}
