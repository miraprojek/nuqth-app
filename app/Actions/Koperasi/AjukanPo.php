<?php

namespace App\Actions\Koperasi;

use App\Accounting\AntreanPersetujuan;
use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusKoperasi;
use App\Models\KoperasiPo;
use App\Queries\Koperasi\IsiPesanan;

/**
 * Ajukan draf PO (D-207). Di bawah ambang transaksi besar langsung dipesan; selebihnya menunggu penyetuju lain. R2.
 *
 * Input: id
 */
final class AjukanPo extends Action
{
    use CakupanOutlet;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Ajukan pesanan barang';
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
        return ['id' => ['required', 'integer', 'exists:koperasi_po,id']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $po = KoperasiPo::query()->withoutGlobalScopes(['unit'])->lockForUpdate()->findOrFail((int) $input['id']);

        if ($po->status !== StatusKoperasi::Draf) {
            return ActionResult::rejected("Pesanan {$po->nomor} sudah diajukan.");
        }

        $tunggu = AntreanPersetujuan::perluPersetujuan($po->total);
        $po->forceFill(['status' => $tunggu ? StatusKoperasi::Menunggu : StatusKoperasi::Dipesan, 'diajukan_oleh' => $actor->userId, 'alasan' => null, 'dipesan_at' => $tunggu ? null : now()])->save();

        if (! $tunggu) {
            $po->forceFill(['data' => IsiPesanan::beku($po)])->save();
        }

        return ActionResult::ok(data: ['id' => $po->id, 'status' => $po->status->value], subject: $po, before: ['status' => 'draf'], after: ['status' => $po->status->value, 'total' => $po->total],
            message: $tunggu ? "Pesanan {$po->nomor} (".Rupiah::format($po->total).') menunggu persetujuan pejabat lain.' : "Pesanan {$po->nomor} siap dikirim ke vendor.");
    }
}
