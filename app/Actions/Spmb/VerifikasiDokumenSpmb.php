<?php

namespace App\Actions\Spmb;

use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusDokumenSpmb;
use App\Models\SpmbDokumen;
use Illuminate\Validation\Rule;

/**
 * Panitia menandai satu berkas sah atau perlu diganti (dengan catatan yang tampil di halaman Cek Status). R1.
 *
 * Input: spmb_dokumen_id, status (sah|perbaiki), catatan? (wajib bila perbaiki).
 */
final class VerifikasiDokumenSpmb extends AksiSpmb
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Periksa berkas SPMB';
    }

    public function permission(): string
    {
        return 'spmb.verifikasi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $d = SpmbDokumen::query()->find(self::id($input, 'spmb_dokumen_id'));

        return parent::authorize($actor, $input) && ($d === null || $this->bolehPendaftar($actor, $d->spmb_pendaftar_id));
    }

    public function rules(array $input): array
    {
        return [
            'spmb_dokumen_id' => ['required', 'integer', Rule::exists('spmb_dokumen', 'id')->whereNull('deleted_at')],
            'status' => ['required', Rule::in([StatusDokumenSpmb::Sah->value, StatusDokumenSpmb::Perbaiki->value])],
            'catatan' => ['nullable', 'required_if:status,perbaiki', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $d = SpmbDokumen::query()->findOrFail((int) $input['spmb_dokumen_id']);
        $lama = $d->status->value;
        $d->update(['status' => $input['status'], 'catatan' => $input['catatan'] ?? null, 'diperiksa_oleh' => $actor->userId, 'diperiksa_pada' => now()]);

        return ActionResult::ok(data: ['id' => $d->id, 'status' => $d->status->value], subject: $d->pendaftar,
            before: ['dokumen_'.$d->id => $lama], after: ['dokumen_'.$d->id => $d->status->value, 'jenis' => $d->jenis],
            message: "Berkas {$d->label()}: {$d->status->getLabel()}.");
    }
}
