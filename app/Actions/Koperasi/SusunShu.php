<?php

namespace App\Actions\Koperasi;

use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusKoperasi;
use App\Models\KoperasiShu;
use App\Models\Unit;
use App\Queries\Koperasi\HasilUsaha;
use App\Support\Keuangan\Penomoran;
use App\Support\Koperasi\AlokasiShu;
use Closure;

/**
 * Hitung SHU satu unit untuk tahun yang bukunya sudah ditutup dan ajukan untuk disahkan (D-213). SHU yang dikembalikan disusun ulang di nomor yang sama. R2.
 *
 * Input: unit_id, tahun, alokasi (cadangan|pengembangan|insentif|sosial → basis poin, jumlah 10.000), catatan?
 */
final class SusunShu extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Susun SHU koperasi';
    }

    public function permission(): string
    {
        return 'koperasi.shu_susun';
    }

    public function feature(): string
    {
        return 'koperasi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitInput($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'tahun' => ['required', 'integer', 'min:2000', 'max:'.now()->year],
            'alokasi' => ['required', 'array:'.implode(',', array_keys(AlokasiShu::POS)), function (string $attribute, mixed $value, Closure $fail): void {
                if (array_sum(array_map(intval(...), (array) $value)) !== AlokasiShu::PENUH) {
                    $fail('Jumlah alokasi harus tepat 100%.');
                }
            }],
            ...array_fill_keys(array_map(fn (string $k): string => 'alokasi.'.$k, array_keys(AlokasiShu::POS)), ['required', 'integer', 'between:0,'.AlokasiShu::PENUH]),
            'catatan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $tahun = (int) $input['tahun'];
        $unit = Unit::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail((int) $input['unit_id']);
        $kunci = "{$unit->id}-{$tahun}";
        $shu = KoperasiShu::query()->withoutGlobalScopes(['unit'])->where('kunci', $kunci)->lockForUpdate()->first();

        if ($shu !== null && $shu->status !== StatusKoperasi::Draf) {
            return ActionResult::rejected("SHU {$unit->nama} tahun {$tahun} sudah ada ({$shu->nomor}, {$shu->status->getLabel()}).");
        }

        if (($alasan = HasilUsaha::belumDitutup($tahun)) !== null) {
            return ActionResult::rejected($alasan);
        }

        $komponen = HasilUsaha::hitung("{$tahun}-01-01", "{$tahun}-12-31", $unit->id);

        if ($komponen['hasil'] <= 0) {
            return ActionResult::rejected("Hasil usaha koperasi {$unit->nama} tahun {$tahun} ".Rupiah::format($komponen['hasil']).'. Tidak ada SHU yang bisa dibagi.');
        }

        $bagi = AlokasiShu::hitung($komponen['hasil'], array_map(intval(...), $input['alokasi']));
        $shu ??= new KoperasiShu(['nomor' => Penomoran::berikut('koperasi_shu', "SHU-{$tahun}-"), 'unit_id' => $unit->id, 'tahun' => $tahun, 'kunci' => $kunci]);
        $sebelum = $shu->exists ? $shu->only(['total', 'alokasi']) : [];
        $shu->forceFill(['status' => StatusKoperasi::Diajukan, 'komponen' => $komponen, 'total' => $komponen['hasil'], 'alokasi' => $bagi['pos'], 'sisa_pembulatan' => $bagi['sisa'],
            'catatan' => $input['catatan'] ?? null, 'disusun_oleh' => $actor->userId])->save();

        $tanpaUnit = HasilUsaha::pendapatanTanpaUnit("{$tahun}-01-01", "{$tahun}-12-31");

        return ActionResult::ok(data: ['id' => $shu->id, 'nomor' => $shu->nomor, 'total' => $shu->total, 'alokasi' => $bagi['pos'], 'sisa_pembulatan' => $bagi['sisa']], subject: $shu, before: $sebelum,
            after: ['komponen' => $komponen, 'alokasi' => $bagi['pos'], 'sisa_pembulatan' => $bagi['sisa']],
            warnings: $tanpaUnit === 0 ? [] : ['Ada pendapatan '.Rupiah::format($tanpaUnit).' dari outlet tanpa unit yang tidak masuk SHU ini.'],
            message: "SHU {$shu->nomor} sebesar ".Rupiah::format($shu->total).' menunggu pengesahan.');
    }
}
