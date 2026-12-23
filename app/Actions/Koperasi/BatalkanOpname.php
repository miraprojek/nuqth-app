<?php

namespace App\Actions\Koperasi;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusKoperasi;
use App\Models\KoperasiOpname;

/**
 * Batalkan sesi opname yang belum disahkan; stok tidak berubah (D-208). R1.
 *
 * Input: id, catatan
 */
final class BatalkanOpname extends Action
{
    use CakupanOutlet;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Batalkan stock opname';
    }

    public function permission(): string
    {
        return 'koperasi.opname';
    }

    public function feature(): string
    {
        return 'koperasi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehOutletDari($actor, 'koperasi_opname', self::id($input, 'id'));
    }

    public function rules(array $input): array
    {
        return ['id' => ['required', 'integer', 'exists:koperasi_opname,id'], 'catatan' => ['required', 'string', 'min:5', 'max:255']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $o = KoperasiOpname::query()->withoutGlobalScopes(['unit'])->lockForUpdate()->findOrFail((int) $input['id']);
        $sebelum = $o->status;

        if (! in_array($sebelum, [StatusKoperasi::Hitung, StatusKoperasi::Diajukan], true)) {
            return ActionResult::rejected("Opname {$o->nomor} sudah selesai.");
        }

        $o->forceFill(['status' => StatusKoperasi::Batal, 'kunci_aktif' => null, 'catatan' => $input['catatan']])->save();

        return ActionResult::ok(data: ['id' => $o->id], subject: $o, before: ['status' => $sebelum->value], after: ['status' => 'batal', 'catatan' => $input['catatan']], message: "Opname {$o->nomor} dibatalkan.");
    }
}
