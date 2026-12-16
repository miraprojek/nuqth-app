<?php

namespace App\Actions\Cms;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusBerita;
use App\Models\Berita;

/** Terbitkan (opsional terjadwal) atau tarik kembali berita ke draf. R1. Input: berita_id, aksi (terbit|tarik), terbit_pada? */
final class TerbitkanBerita extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Terbitkan berita';
    }

    public function permission(): string
    {
        return 'cms.terbit';
    }

    public function rules(array $input): array
    {
        return [
            'berita_id' => ['required', 'integer', 'exists:berita,id'],
            'aksi' => ['required', 'in:terbit,tarik'],
            'terbit_pada' => ['nullable', 'date'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $b = Berita::query()->findOrFail((int) $input['berita_id']);
        $before = ['status' => $b->status->value, 'terbit_pada' => $b->terbit_pada?->toDateTimeString()];

        if ($input['aksi'] === 'terbit') {
            $b->forceFill(['status' => StatusBerita::Terbit, 'terbit_pada' => $input['terbit_pada'] ?? now()])->save();
        } else {
            $b->forceFill(['status' => StatusBerita::Draf])->save();
        }

        return ActionResult::ok(data: ['id' => $b->id], subject: $b, before: $before,
            after: ['status' => $b->status->value, 'terbit_pada' => $b->terbit_pada?->toDateTimeString()],
            message: $input['aksi'] === 'terbit' ? 'Berita diterbitkan.' : 'Berita ditarik ke draf.');
    }
}
