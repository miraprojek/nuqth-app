<?php

namespace App\Actions\Koperasi;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusKoperasi;
use App\Models\KoperasiPo;
use App\Queries\Koperasi\IsiPesanan;

/**
 * Setujui atau kembalikan PO bernilai besar; penyetuju bukan pembuat atau pengaju (D-207). R2.
 *
 * Input: id, setujui (bool), alasan? (wajib bila dikembalikan)
 */
final class SetujuiPo extends Action
{
    use CakupanOutlet;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Putuskan pesanan barang';
    }

    public function permission(): string
    {
        return 'koperasi.po_setujui';
    }

    public function feature(): string
    {
        return 'koperasi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehOutletDari($actor, 'koperasi_po', self::id($input, 'id'));
    }

    public function rules(array $input): array
    {
        return [
            'id' => ['required', 'integer', 'exists:koperasi_po,id'],
            'setujui' => ['required', 'boolean'],
            'alasan' => ['nullable', 'required_if:setujui,false,0', 'string', 'min:5', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $po = KoperasiPo::query()->withoutGlobalScopes(['unit'])->lockForUpdate()->findOrFail((int) $input['id']);

        if ($po->status !== StatusKoperasi::Menunggu) {
            return ActionResult::rejected("Pesanan {$po->nomor} tidak sedang menunggu persetujuan.");
        }

        if ($actor->userId === null || in_array($actor->userId, [$po->created_by, $po->updated_by, $po->diajukan_oleh], true)) {
            return ActionResult::rejected('Pesanan harus disetujui orang lain, bukan pembuat atau pengajunya.');
        }

        if ($input['setujui']) {
            $po->forceFill(['status' => StatusKoperasi::Dipesan, 'disetujui_oleh' => $actor->userId, 'dipesan_at' => now()])->save();
            $po->forceFill(['data' => IsiPesanan::beku($po)])->save();
        } else {
            $po->forceFill(['status' => StatusKoperasi::Draf, 'alasan' => $input['alasan']])->save();
        }

        return ActionResult::ok(data: ['id' => $po->id, 'status' => $po->status->value], subject: $po, before: ['status' => 'menunggu'], after: ['status' => $po->status->value, 'alasan' => $input['alasan'] ?? null],
            message: $input['setujui'] ? "Pesanan {$po->nomor} disetujui." : "Pesanan {$po->nomor} dikembalikan menjadi draf.");
    }
}
