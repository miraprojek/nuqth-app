<?php

namespace App\Actions\Koperasi;

use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusKoperasi;
use App\Models\KoperasiShift;
use App\Support\Keuangan\Penomoran;
use App\Support\Koperasi\ShiftKasir;
use Illuminate\Validation\Rule;

/**
 * Buka shift kasir dengan modal awal di laci (D-206). Satu shift terbuka per outlet; modal tidak dijurnal karena
 * uangnya memang sudah di kas outlet. R1.
 *
 * Input: outlet_id, modal_awal
 */
final class BukaShift extends Action
{
    use CakupanOutlet;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Buka shift kasir';
    }

    public function permission(): string
    {
        return 'koperasi.kasir';
    }

    public function feature(): string
    {
        return 'koperasi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $actor->userId !== null && $this->bolehOutlet($actor, self::id($input, 'outlet_id'));
    }

    public function rules(array $input): array
    {
        return [
            'outlet_id' => ['required', 'integer', Rule::exists('outlet', 'id')->where('is_aktif', true)],
            'modal_awal' => ['required', 'integer', 'min:0', 'max:100000000'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $outlet = ShiftKasir::kunciOutlet((int) $input['outlet_id']);
        $ada = ShiftKasir::terbuka($outlet->id);

        if ($ada !== null) {
            return ActionResult::rejected("Outlet {$outlet->nama} masih punya shift terbuka {$ada->nomor} (".($ada->kasir->name ?? 'kasir lain').'). Tutup dulu shift itu.');
        }

        $s = KoperasiShift::query()->create([
            'nomor' => Penomoran::berikut('koperasi_shift', 'SH-'.$outlet->kode.'-'.now()->format('ymd').'-', 3), 'unit_id' => $outlet->unit_id, 'outlet_id' => $outlet->id,
            'kasir_id' => $actor->userId, 'kunci_buka' => $outlet->id, 'status' => StatusKoperasi::Buka, 'dibuka_at' => now(), 'modal_awal' => (int) $input['modal_awal'],
        ]);

        return ActionResult::ok(data: ['id' => $s->id, 'nomor' => $s->nomor], subject: $s, before: [], after: ['nomor' => $s->nomor, 'outlet' => $outlet->nama, 'modal_awal' => $s->modal_awal],
            message: "Shift {$s->nomor} dibuka dengan modal ".Rupiah::format($s->modal_awal).'.');
    }
}
