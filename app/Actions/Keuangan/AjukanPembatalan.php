<?php

namespace App\Actions\Keuangan;

use App\Accounting\AntreanPersetujuan;
use App\Accounting\Pembatalan;
use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisPersetujuan;
use App\Support\AksesUnit;
use Illuminate\Validation\Rule;

/**
 * Ajukan pembatalan (void) transaksi terposting (SPEC §9 butir 2). Transaksi tidak berubah sampai pengajuan
 * disetujui user lain lewat PutuskanPersetujuan (pemisahan tugas). R2.
 *
 * Input: subjek_type (pembayaran|tagihan|tagihan_potongan|kas_transaksi|jurnal), subjek_id, alasan
 */
final class AjukanPembatalan extends Action
{
    public function __construct(private readonly Pembatalan $pembatalan) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Ajukan pembatalan transaksi';
    }

    public function permission(): string
    {
        return 'pembatalan.ajukan';
    }

    public function rules(array $input): array
    {
        return [
            'subjek_type' => ['required', Rule::in(Pembatalan::semuaSubjek())],
            'subjek_id' => ['required', 'integer', 'min:1'],
            'alasan' => ['required', 'string', 'min:10', 'max:500'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $tipe = (string) $input['subjek_type'];
        $subjek = $this->pembatalan->muat($tipe, (int) $input['subjek_id']);
        $info = $this->pembatalan->periksa($tipe, $subjek);

        if (! AksesUnit::boleh($actor, $info['unit_id']) && $info['unit_id'] !== null) {
            return ActionResult::rejected('Transaksi ini di luar unit Anda.');
        }

        $persetujuan = AntreanPersetujuan::ajukan(
            JenisPersetujuan::Pembatalan, $tipe, (int) $subjek->getKey(), $info['ringkasan'], $info['nominal'], $info['dampak'], trim((string) $input['alasan']),
        );

        return ActionResult::ok(
            data: ['persetujuan_id' => $persetujuan->id, 'dampak' => $info['dampak']],
            subject: $persetujuan,
            before: [],
            after: ['jenis' => 'pembatalan', 'subjek' => "{$tipe}#{$subjek->getKey()}", 'nominal' => $info['nominal'], 'alasan' => $persetujuan->alasan],
            message: 'Pembatalan diajukan dan menunggu persetujuan pejabat lain.',
        );
    }
}
