<?php

namespace App\Actions\Koperasi;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusKoperasi;
use App\Models\KoperasiOpname;
use App\Support\Keuangan\Penomoran;
use App\Support\Koperasi\ShiftKasir;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Buka sesi stock opname untuk satu outlet barang (D-208); satu sesi aktif per outlet. R1.
 *
 * Input: outlet_id, catatan?
 */
final class MulaiOpname extends Action
{
    use CakupanOutlet;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Mulai stock opname';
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
        return parent::authorize($actor, $input) && $this->bolehOutlet($actor, self::id($input, 'outlet_id'));
    }

    public function rules(array $input): array
    {
        return ['outlet_id' => ['required', 'integer', Rule::exists('outlet', 'id')->where('is_aktif', true)->where('tipe', 'barang')], 'catatan' => ['nullable', 'string', 'max:255']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $outlet = ShiftKasir::kunciOutlet((int) $input['outlet_id']);
        $ada = KoperasiOpname::query()->withoutGlobalScopes(['unit'])->where('kunci_aktif', $outlet->id)->first();

        if ($ada !== null) {
            return ActionResult::rejected("Outlet {$outlet->nama} masih punya opname {$ada->nomor} yang belum selesai.");
        }

        $o = KoperasiOpname::query()->create(['nomor' => Penomoran::berikut('koperasi_opname', 'SO-'.$outlet->kode.'-'.now()->format('Ym').'-', 3), 'unit_id' => $outlet->unit_id, 'outlet_id' => $outlet->id,
            'kunci_aktif' => $outlet->id, 'status' => StatusKoperasi::Hitung, 'tanggal' => Carbon::today()->toDateString(), 'catatan' => $input['catatan'] ?? null]);

        return ActionResult::ok(data: ['id' => $o->id, 'nomor' => $o->nomor], subject: $o, before: [], after: ['nomor' => $o->nomor, 'outlet' => $outlet->nama], message: "Opname {$o->nomor} dimulai.");
    }
}
