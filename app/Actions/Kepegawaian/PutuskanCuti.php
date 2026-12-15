<?php

namespace App\Actions\Kepegawaian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\MetodeAbsen;
use App\Enums\StatusAbsenPegawai;
use App\Enums\StatusDokumen;
use App\Models\AbsensiPegawai;
use App\Models\CutiPengajuan;
use App\Models\Pegawai;
use App\Support\AksesUnit;

/**
 * Setujui/tolak pengajuan cuti (pemisahan tugas: bukan pengaju & bukan pegawai ybs). Disetujui → absensi pegawai
 * berstatus cuti pada setiap hari kerja (tidak menimpa catatan hadir). R2.
 *
 * Input: id, setujui (bool), catatan?
 */
final class PutuskanCuti extends Action
{
    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Putuskan pengajuan cuti';
    }

    public function permission(): string
    {
        return 'cuti.setujui';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if (! parent::authorize($actor, $input)) {
            return false;
        }

        $c = CutiPengajuan::query()->find(self::id($input, 'id'));

        if ($c === null) {
            return true;
        }

        $pegawai = Pegawai::query()->withoutGlobalScopes()->find($c->pegawai_id);

        return AksesUnit::boleh($actor, $pegawai?->unit_id) || $pegawai?->unit_id === null;
    }

    public function rules(array $input): array
    {
        return [
            'id' => ['required', 'integer', 'exists:cuti_pengajuan,id'],
            'setujui' => ['required', 'boolean'],
            'catatan' => [($input['setujui'] ?? true) ? 'nullable' : 'required', 'string', 'max:500'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $c = CutiPengajuan::query()->with('jenis')->lockForUpdate()->findOrFail((int) $input['id']);
        $pegawai = Pegawai::query()->withoutGlobalScopes()->findOrFail($c->pegawai_id);

        if ($c->status !== StatusDokumen::Diajukan) {
            return ActionResult::rejected('Pengajuan ini sudah diputuskan.');
        }

        if ($actor->userId !== null && ($actor->userId === $c->diajukan_oleh || $actor->userId === $pegawai->user_id)) {
            return ActionResult::rejected('Pengajuan cuti harus diputuskan oleh pejabat lain (pemisahan tugas).');
        }

        $setujui = (bool) $input['setujui'];
        $c->forceFill([
            'status' => $setujui ? StatusDokumen::Disetujui : StatusDokumen::Ditolak,
            'diputuskan_oleh' => $actor->userId, 'diputuskan_pada' => now(), 'catatan_keputusan' => $input['catatan'] ?? null,
        ])->save();

        $hari = 0;

        if ($setujui) {
            foreach (AjukanCuti::hariKerja($c->mulai->toDateString(), $c->selesai->toDateString()) as $tgl) {
                $ada = AbsensiPegawai::query()->withoutGlobalScopes()->where('pegawai_id', $pegawai->id)->whereDate('tanggal', $tgl)->first();

                if ($ada !== null && $ada->status !== StatusAbsenPegawai::Alpa) {
                    continue;
                }

                $data = ['status' => StatusAbsenPegawai::Cuti, 'metode' => MetodeAbsen::Manual, 'keterangan' => "Cuti {$c->jenis?->nama} disetujui", 'dicatat_oleh' => $actor->userId];
                $ada !== null
                    ? $ada->forceFill($data)->save()
                    : AbsensiPegawai::query()->create($data + ['pegawai_id' => $pegawai->id, 'unit_id' => $pegawai->unit_id, 'tanggal' => $tgl]);
                $hari++;
            }
        }

        return ActionResult::ok(data: ['id' => $c->id, 'status' => $c->status->value, 'absensi_dicatat' => $hari], subject: $c,
            before: ['status' => 'diajukan'], after: ['status' => $c->status->value, 'catatan' => $c->catatan_keputusan],
            message: $setujui ? "Cuti disetujui; {$hari} hari tercatat di absensi." : 'Pengajuan cuti ditolak.');
    }
}
