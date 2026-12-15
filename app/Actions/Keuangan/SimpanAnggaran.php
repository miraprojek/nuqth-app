<?php

namespace App\Actions\Keuangan;

use App\Accounting\DanaBos;
use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusDokumen;
use App\Models\Anggaran;
use App\Support\FeatureFlags;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Susun anggaran RAPBS (seluruh pendapatan/belanja) atau RKAS BOS per unit & tahun (SPEC §6.11, D-088).
 * Hanya draf yang dapat diubah. RKAS BOS: belanja honor ≤ batas persen pagu & total ≤ pagu. R2.
 *
 * Input: id?, unit_id?, tahun, jenis (rapbs|rkas_bos), nama, pagu_pendapatan?, baris: [{akun_id, uraian, komponen_bos?, jumlah}]
 */
final class SimpanAnggaran extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Simpan anggaran';
    }

    public function permission(): string
    {
        return 'anggaran.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, $input);
    }

    public function rules(array $input): array
    {
        $bos = ($input['jenis'] ?? null) === 'rkas_bos';

        return [
            'id' => ['nullable', 'integer', 'exists:anggaran,id'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'tahun' => ['required', 'integer', 'between:2020,2100'],
            'jenis' => ['required', Rule::in(['rapbs', 'rkas_bos'])],
            'nama' => ['required', 'string', 'max:150'],
            'pagu_pendapatan' => [$bos ? 'required' : 'nullable', 'integer', 'min:0'],
            'baris' => ['required', 'array', 'min:1'],
            'baris.*.akun_id' => ['required', 'integer', Rule::exists('akun', 'id')->where('is_header', false)],
            'baris.*.uraian' => ['required', 'string', 'max:255'],
            'baris.*.komponen_bos' => [$bos ? 'required' : 'nullable', Rule::in(array_keys(DanaBos::KOMPONEN))],
            'baris.*.jumlah' => ['required', 'integer', 'min:0'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $bos = $input['jenis'] === 'rkas_bos';

        if ($bos && ! app(FeatureFlags::class)->enabled('bos', isset($input['unit_id']) ? (int) $input['unit_id'] : null)) {
            return ActionResult::rejected('Modul Dana BOS tidak aktif.');
        }

        $baris = array_map(fn (array $b): array => ['akun_id' => (int) $b['akun_id'], 'uraian' => trim((string) $b['uraian']),
            'komponen_bos' => $bos ? (string) $b['komponen_bos'] : null, 'jumlah' => (int) $b['jumlah']], array_values((array) $input['baris']));
        $total = array_sum(array_column($baris, 'jumlah'));
        $pagu = (int) ($input['pagu_pendapatan'] ?? 0);

        if ($bos) {
            $honor = array_sum(array_map(fn (array $b): int => $b['komponen_bos'] === 'honor' ? $b['jumlah'] : 0, $baris));
            $batas = intdiv($pagu * DanaBos::persenHonor(), 100);

            if ($honor > $batas) {
                throw ValidationException::withMessages(['baris' => 'Belanja honor '.Rupiah::format($honor).' melebihi batas '.DanaBos::persenHonor().'% pagu ('.Rupiah::format($batas).').']);
            }

            if ($total > $pagu) {
                throw ValidationException::withMessages(['baris' => 'Total belanja RKAS '.Rupiah::format($total).' melebihi pagu BOS '.Rupiah::format($pagu).'.']);
            }
        }

        $id = self::id($input, 'id');
        $a = $id === null ? new Anggaran : Anggaran::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($id);

        if ($a->exists && $a->status !== StatusDokumen::Draf) {
            return ActionResult::rejected('Anggaran yang sudah disahkan tidak dapat diubah.');
        }

        $sebelum = $a->exists ? ['total' => (int) $a->baris()->sum('jumlah'), 'baris' => $a->baris()->count()] : [];
        $a->fill(['unit_id' => $input['unit_id'] ?? null, 'tahun' => $input['tahun'], 'jenis' => $input['jenis'], 'nama' => trim((string) $input['nama']),
            'pagu_pendapatan' => $pagu, 'status' => StatusDokumen::Draf])->save();
        $a->baris()->delete();

        foreach ($baris as $b) {
            $a->baris()->create($b);
        }

        return ActionResult::ok(data: ['id' => $a->id, 'total' => $total], subject: $a, before: $sebelum, after: ['total' => $total, 'baris' => count($baris), 'pagu' => $pagu],
            message: "Anggaran {$a->nama} disimpan (".Rupiah::format($total).').');
    }
}
