<?php

namespace App\Actions\Koperasi;

use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\KoperasiShu;
use App\Support\AksesUnit;
use App\Support\Koperasi\DokumenKoperasi;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Terbitkan kode verifikasi dokumen koperasi (sekali per dokumen) dan catat setiap unduhan PDF atau Excel (D-211). R1.
 *
 * Input: jenis (shift|po|opname|shu), id (PDF) | dari, sampai (Excel, paling lama satu tahun)
 *        jenis laporan: dari, sampai, format (pdf|xlsx), unit_id?, outlet_id? (tanpa unit hanya untuk akses semua unit)
 *        jenis reward: dari, sampai (rekap Excel; barisnya dibatasi ke unit pengguna)
 */
final class CetakDokumenKoperasi extends Action
{
    use CakupanOutlet, CakupanUnit;

    /** Unduhan berjalan tanpa kode verifikasi → izin. */
    public const BERJALAN = ['laporan' => 'keuangan.laporan', 'reward' => 'reward.view'];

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
        $berjalan = self::BERJALAN[$input['jenis'] ?? ''] ?? null;

        if ($berjalan !== null) {
            $unitId = self::id($input, 'unit_id');
            $outletId = self::id($input, 'outlet_id');

            return ($actor->isSystem() || $actor->can($berjalan)) && ($input['jenis'] === 'reward' || AksesUnit::boleh($actor, $unitId))
                && ($outletId === null || $unitId === null || (int) DB::table('outlet')->where('id', $outletId)->value('unit_id') === $unitId);
        }

        $jenis = DokumenKoperasi::JENIS[$input['jenis'] ?? ''] ?? null;
        $id = self::id($input, 'id');

        return $jenis !== null && ($actor->isSystem() || $actor->can($jenis['izin']))
            && ($id === null || ($jenis['model'] === KoperasiShu::class ? $this->bolehUnitTarget($actor, KoperasiShu::class, $id) : $this->bolehOutletDari($actor, $jenis['tabel'], $id)));
    }

    public function rules(array $input): array
    {
        return [
            'jenis' => ['required', Rule::in([...array_keys(DokumenKoperasi::JENIS), ...array_keys(self::BERJALAN)])],
            'id' => ['nullable', 'required_without:dari', 'prohibited_if:jenis,'.implode(',', array_keys(self::BERJALAN)), 'integer'],
            'dari' => ['nullable', 'required_without:id', 'date_format:Y-m-d'],
            'sampai' => ['nullable', 'required_with:dari', 'date_format:Y-m-d', 'after_or_equal:dari',
                ...(is_string($input['dari'] ?? null) && strtotime($input['dari']) !== false ? ['before_or_equal:'.Carbon::parse($input['dari'])->addYear()->toDateString()] : [])],
            'format' => ['nullable', Rule::in(['pdf', 'xlsx'])],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'outlet_id' => ['nullable', 'integer', 'exists:outlet,id'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $id = self::id($input, 'id');

        if ($id === null) {
            return ActionResult::ok(data: [], before: [], after: ['jenis' => $input['jenis'], 'format' => $input['format'] ?? 'xlsx', 'dari' => $input['dari'], 'sampai' => $input['sampai'], ...array_filter(['unit_id' => self::id($input, 'unit_id'), 'outlet_id' => self::id($input, 'outlet_id')])], message: 'Ekspor dicatat.');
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
