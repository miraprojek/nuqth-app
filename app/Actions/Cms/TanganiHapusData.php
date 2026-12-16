<?php

namespace App\Actions\Cms;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusHapusData;
use App\Models\PermintaanHapusData;
use Illuminate\Validation\Rule;

/** Ubah status permintaan hapus data + catatan tindak lanjut. R1. Input: permintaan_hapus_data_id, status, catatan? */
final class TanganiHapusData extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Tangani permintaan hapus data';
    }

    public function permission(): string
    {
        return 'cms.privasi';
    }

    public function rules(array $input): array
    {
        return [
            'permintaan_hapus_data_id' => ['required', 'integer', 'exists:permintaan_hapus_data,id'],
            'status' => ['required', Rule::enum(StatusHapusData::class)->except([StatusHapusData::Baru])],
            'catatan' => [Rule::requiredIf(($input['status'] ?? null) === 'ditolak'), 'nullable', 'string', 'max:1000'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $p = PermintaanHapusData::query()->findOrFail((int) $input['permintaan_hapus_data_id']);
        $before = ['status' => $p->status->value];
        $p->forceFill(['status' => $input['status'], 'catatan' => $input['catatan'] ?? $p->catatan, 'ditangani_oleh' => $actor->userId, 'ditangani_pada' => now()])->save();

        return ActionResult::ok(data: ['id' => $p->id], subject: $p, before: $before, after: ['status' => $p->status->value], message: 'Permintaan hapus data diperbarui.');
    }
}
