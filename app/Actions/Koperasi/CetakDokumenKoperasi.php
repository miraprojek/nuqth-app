<?php

namespace App\Actions\Koperasi;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\KoperasiShu;
use App\Support\Koperasi\DokumenKoperasi;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Terbitkan kode verifikasi dokumen koperasi (sekali per dokumen) dan catat setiap unduhan PDF atau Excel (D-211). R1.
 *
 * Input: jenis (shift|po|opname|shu), id (PDF) | dari, sampai (Excel, paling lama satu tahun)
 */
final class CetakDokumenKoperasi extends Action
{
    use CakupanOutlet, CakupanUnit;

    public function __construct(private readonly DokumenKoperasi $dokumen) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Cetak dokumen koperasi';
    }

    public function feature(): string
    {
        return 'koperasi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $jenis = DokumenKoperasi::JENIS[$input['jenis'] ?? ''] ?? null;
        $id = self::id($input, 'id');

        return $jenis !== null && ($actor->isSystem() || $actor->can($jenis['izin']))
            && ($id === null || ($jenis['model'] === KoperasiShu::class ? $this->bolehUnitTarget($actor, KoperasiShu::class, $id) : $this->bolehOutletDari($actor, $jenis['tabel'], $id)));
    }

    public function rules(array $input): array
    {
        return [
            'jenis' => ['required', Rule::in(array_keys(DokumenKoperasi::JENIS))],
            'id' => ['nullable', 'required_without:dari', 'integer'],
            'dari' => ['nullable', 'required_without:id', 'date_format:Y-m-d'],
            'sampai' => ['nullable', 'required_with:dari', 'date_format:Y-m-d', 'after_or_equal:dari',
                ...(is_string($input['dari'] ?? null) && strtotime($input['dari']) !== false ? ['before_or_equal:'.Carbon::parse($input['dari'])->addYear()->toDateString()] : [])],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $id = self::id($input, 'id');

        if ($id === null) {
            return ActionResult::ok(data: [], before: [], after: ['jenis' => $input['jenis'], 'format' => 'xlsx', 'dari' => $input['dari'], 'sampai' => $input['sampai']], message: 'Ekspor dicatat.');
        }

        $m = DokumenKoperasi::cari($input['jenis'], $id);

        if (! DokumenKoperasi::siap($m)) {
            return ActionResult::rejected("Dokumen {$m->nomor} belum bisa dicetak karena belum final.");
        }

        if (! $m instanceof KoperasiShu && $m->unit_id === null) {
            return ActionResult::rejected("Outlet {$m->outlet->nama} belum punya unit. Isi unitnya supaya dokumen memakai kop yang benar.");
        }

        if (DokumenKoperasi::dicabut($input['jenis'], $m)) {
            return ActionResult::rejected("Dokumen {$m->nomor} sudah dicabut dan tidak bisa dicetak lagi.");
        }

        $dok = $this->dokumen->terbitkan($input['jenis'], $m, $actor->userId);

        return ActionResult::ok(data: ['dokumen_id' => $dok->id, 'kode' => $dok->kode], subject: $m, before: [], after: ['jenis' => $input['jenis'], 'nomor' => $m->nomor, 'format' => 'pdf', 'kode' => $dok->kode], message: 'Dokumen siap dicetak.');
    }
}
