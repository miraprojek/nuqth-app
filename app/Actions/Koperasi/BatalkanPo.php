<?php

namespace App\Actions\Koperasi;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusKoperasi;
use App\Models\KoperasiPo;
use App\Support\Koperasi\DokumenKoperasi;

/**
 * Batalkan PO yang belum diterima, atau tutup sisa PO yang baru diterima sebagian (D-207). R1.
 *
 * Input: id, alasan
 */
final class BatalkanPo extends Action
{
    use CakupanOutlet;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Batalkan pesanan barang';
    }

    public function permission(): string
    {
        return 'koperasi.po';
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
        return ['id' => ['required', 'integer', 'exists:koperasi_po,id'], 'alasan' => ['required', 'string', 'min:5', 'max:255']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $po = KoperasiPo::query()->withoutGlobalScopes(['unit'])->lockForUpdate()->findOrFail((int) $input['id']);
        $sebelum = $po->status;

        if (! in_array($sebelum, [StatusKoperasi::Draf, StatusKoperasi::Menunggu, StatusKoperasi::Dipesan, StatusKoperasi::Sebagian], true)) {
            return ActionResult::rejected("Pesanan {$po->nomor} sudah selesai atau dibatalkan.");
        }

        $po->forceFill(['status' => $sebelum === StatusKoperasi::Sebagian ? StatusKoperasi::Ditutup : StatusKoperasi::Batal, 'alasan' => $input['alasan']])->save();

        if ($po->status === StatusKoperasi::Batal) {
            DokumenKoperasi::cabut('po', $po, 'Pesanan dibatalkan: '.$input['alasan'], $actor->userId);
        }

        return ActionResult::ok(data: ['id' => $po->id, 'status' => $po->status->value], subject: $po, before: ['status' => $sebelum->value], after: ['status' => $po->status->value, 'alasan' => $input['alasan']],
            message: $po->status === StatusKoperasi::Ditutup ? "Sisa pesanan {$po->nomor} ditutup." : "Pesanan {$po->nomor} dibatalkan.");
    }
}
