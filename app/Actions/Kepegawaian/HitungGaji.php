<?php

namespace App\Actions\Kepegawaian;

use App\Accounting\Penggajian;
use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;

/**
 * Hitung (ulang) draf gaji & honor satu bulan per unit (D-084). Belum menjurnal. R1.
 *
 * Input: tahun, bulan, unit_id? (kosong = pegawai yayasan tanpa unit)
 */
final class HitungGaji extends Action
{
    use CakupanUnit;

    public function __construct(private readonly Penggajian $gaji) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Hitung gaji & honor';
    }

    public function permission(): string
    {
        return 'gaji.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'tahun' => ['required', 'integer', 'between:2020,2100'],
            'bulan' => ['required', 'integer', 'between:1,12'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $p = $this->gaji->hitung((int) $input['tahun'], (int) $input['bulan'], isset($input['unit_id']) ? (int) $input['unit_id'] : null);

        return ActionResult::ok(
            data: ['id' => $p->id, 'nomor' => $p->nomor, 'jumlah_pegawai' => $p->jumlah_pegawai, 'total_bruto' => $p->total_bruto, 'total_neto' => $p->total_neto],
            subject: $p,
            before: [],
            after: ['nomor' => $p->nomor, 'jumlah_pegawai' => $p->jumlah_pegawai, 'total_bruto' => $p->total_bruto, 'total_potongan' => $p->total_potongan],
            message: "Draf {$p->nomor}: {$p->jumlah_pegawai} pegawai, neto ".Rupiah::format($p->total_neto).'.',
        );
    }
}
