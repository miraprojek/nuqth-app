<?php

namespace App\Actions\Kinerja;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusAdministrasi;
use App\Kinerja\ButirAdministrasi;
use App\Models\AdministrasiUstadz;

/** Verifikasi atau tolak satu butir checklist administrasi ustadz; penolakan wajib beralasan (SPEC §6.8). R1. */
final class VerifikasiAdministrasiUstadz extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Verifikasi checklist administrasi';
    }

    public function permission(): string
    {
        return 'kinerja.verifikasi';
    }

    public function rules(array $input): array
    {
        return [
            'administrasi_ustadz_id' => ['required', 'integer', 'exists:administrasi_ustadz,id'],
            'keputusan' => ['required', 'in:diverifikasi,ditolak'],
            'catatan' => ['nullable', 'string', 'max:255', 'required_if:keputusan,ditolak'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $a = AdministrasiUstadz::query()->with('pegawai')->findOrFail((int) $input['administrasi_ustadz_id']);
        if ($a->pegawai !== null && $a->pegawai->user_id === $actor->userId) {
            return ActionResult::rejected('Checklist milik sendiri diverifikasi oleh orang lain.');
        }
        $before = ['status' => $a->status->value];
        $status = StatusAdministrasi::from($input['keputusan']);
        $a->forceFill(['status' => $status, 'catatan' => $input['catatan'] ?? $a->catatan, 'diverifikasi_oleh' => $actor->userId, 'diverifikasi_pada' => now()])->save();

        return ActionResult::ok(data: ['id' => $a->id], subject: $a, before: $before, after: ['status' => $status->value],
            message: (ButirAdministrasi::DAFTAR[$a->butir] ?? $a->butir).' · '.($a->pegawai?->nama() ?? '').': '.mb_strtolower($status->getLabel()).'.');
    }
}
