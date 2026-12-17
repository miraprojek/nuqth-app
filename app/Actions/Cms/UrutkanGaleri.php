<?php

namespace App\Actions\Cms;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\GaleriPondok;

/** Simpan urutan tampil galeri (seret-lepas di tabel admin, D-117). R1. Input: urutan (list id terurut) */
final class UrutkanGaleri extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Urutkan galeri pondok';
    }

    public function permission(): string
    {
        return 'cms.kelola';
    }

    public function rules(array $input): array
    {
        return [
            'urutan' => ['required', 'array', 'min:1', 'max:500'],
            'urutan.*' => ['integer', 'distinct', 'exists:galeri_pondok,id'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $before = GaleriPondok::query()->whereIn('id', $input['urutan'])->pluck('urutan', 'id')->mapWithKeys(fn ($u, $id): array => ['galeri_'.$id => $u])->all();
        $after = [];

        foreach (array_values($input['urutan']) as $i => $id) {
            GaleriPondok::query()->whereKey((int) $id)->update(['urutan' => $i + 1]);
            $after['galeri_'.(int) $id] = $i + 1;
        }

        return ActionResult::ok(data: ['jumlah' => count($after)], before: $before, after: $after, message: 'Urutan galeri disimpan.');
    }
}
