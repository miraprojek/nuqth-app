<?php

namespace App\Actions\Komunikasi\Rapat;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusLayanan;
use App\Models\Rapat;
use App\Models\RapatPeserta;
use App\Models\RapatTindakLanjut;

/**
 * Catat notulen, kehadiran, dan tindak lanjut rapat; rapat menjadi selesai. R1.
 * Input: rapat_id, notulen, hadir[] (user id), tindak_lanjut[]{uraian, pj_id?, tenggat?}
 */
final class CatatNotulen extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Catat notulen rapat';
    }

    public function permission(): string
    {
        return 'rapat.kelola';
    }

    public function rules(array $input): array
    {
        return [
            'rapat_id' => ['required', 'integer', 'exists:rapat,id'],
            'notulen' => ['required', 'string', 'max:20000'],
            'hadir' => ['nullable', 'array'],
            'hadir.*' => ['integer'],
            'tindak_lanjut' => ['nullable', 'array', 'max:50'],
            'tindak_lanjut.*.uraian' => ['required', 'string', 'max:500'],
            'tindak_lanjut.*.pj_id' => ['nullable', 'integer', 'exists:users,id'],
            'tindak_lanjut.*.tenggat' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $r = Rapat::query()->withoutGlobalScopes(['unit'])->lockForUpdate()->findOrFail((int) $input['rapat_id']);

        if ($r->status === StatusLayanan::Dibatalkan) {
            return ActionResult::rejected('Rapat dibatalkan.');
        }

        $hadir = array_map('intval', $input['hadir'] ?? []);
        RapatPeserta::query()->where('rapat_id', $r->id)->update(['hadir' => false]);
        RapatPeserta::query()->where('rapat_id', $r->id)->whereIn('user_id', $hadir)->update(['hadir' => true]);

        foreach ($input['tindak_lanjut'] ?? [] as $tl) {
            RapatTindakLanjut::query()->create(['rapat_id' => $r->id, 'uraian' => $tl['uraian'], 'pj_id' => $tl['pj_id'] ?? null,
                'tenggat' => $tl['tenggat'] ?? null, 'status' => StatusLayanan::Terbuka]);
        }

        $r->forceFill(['notulen' => $input['notulen'], 'notulis_id' => $actor->userId, 'status' => StatusLayanan::Selesai, 'selesai' => $r->selesai ?? now()])->save();

        return ActionResult::ok(data: ['id' => $r->id], subject: $r, before: ['status' => 'dijadwalkan'],
            after: ['status' => 'selesai', 'hadir' => count($hadir), 'tindak_lanjut' => count($input['tindak_lanjut'] ?? [])], message: 'Notulen tersimpan.');
    }
}
