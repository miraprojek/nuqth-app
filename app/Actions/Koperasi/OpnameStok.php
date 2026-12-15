<?php

namespace App\Actions\Koperasi;

use App\Accounting\JurnalPoster;
use App\Accounting\PetaAkun;
use App\Accounting\PostingRules\Koperasi;
use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Outlet;
use App\Models\Produk;
use App\Models\StokMutasi;
use Illuminate\Support\Carbon;

/**
 * Stok opname: samakan stok buku dengan hitung fisik; selisih dinilai harga pokok dan dijurnal ke Beban Selisih Persediaan. R2.
 *
 * Input: produk_id, stok_fisik, tanggal?, keterangan?
 */
final class OpnameStok extends Action
{
    public function __construct(private readonly JurnalPoster $poster) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Stok opname koperasi';
    }

    public function permission(): string
    {
        return 'koperasi.kelola';
    }

    public function feature(): string
    {
        return 'koperasi';
    }

    public function rules(array $input): array
    {
        return [
            'produk_id' => ['required', 'integer', 'exists:produk,id'],
            'stok_fisik' => ['required', 'integer', 'min:0'],
            'tanggal' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $p = Produk::query()->lockForUpdate()->findOrFail((int) $input['produk_id']);
        $outlet = Outlet::query()->findOrFail($p->outlet_id);
        $selisihQty = (int) $input['stok_fisik'] - $p->stok;

        if ($outlet->tipe !== 'barang') {
            return ActionResult::rejected('Outlet jasa tidak memiliki stok.');
        }

        if ($selisihQty === 0) {
            return ActionResult::ok(data: ['selisih' => 0], message: "Stok {$p->nama} sesuai; tidak ada penyesuaian.");
        }

        $tanggal = (string) ($input['tanggal'] ?? Carbon::today()->toDateString());
        $nilai = $selisihQty * $p->harga_pokok;
        $m = StokMutasi::query()->create(['produk_id' => $p->id, 'tanggal' => $tanggal, 'jenis' => 'opname', 'qty' => $selisihQty, 'harga_pokok' => $p->harga_pokok,
            'nilai' => $nilai, 'keterangan' => $input['keterangan'] ?? 'Stok opname']);

        if ($nilai !== 0) {
            $jurnal = $this->poster->posting(Koperasi::selisihOpname(PetaAkun::muat(), $tanggal, $outlet->unit_id, $nilai,
                "Opname {$p->nama}: selisih {$selisihQty} {$p->satuan}", $m->id));
            $m->forceFill(['jurnal_id' => $jurnal->id])->save();
        }

        $sebelum = $p->stok;
        $p->forceFill(['stok' => (int) $input['stok_fisik']])->save();

        return ActionResult::ok(data: ['selisih' => $selisihQty, 'nilai' => $nilai], subject: $p, before: ['stok' => $sebelum], after: ['stok' => $p->stok],
            message: "Opname {$p->nama}: selisih {$selisihQty} ({$this->tanda($nilai)}".Rupiah::format(abs($nilai)).').');
    }

    private function tanda(int $nilai): string
    {
        return $nilai < 0 ? '−' : '+';
    }
}
