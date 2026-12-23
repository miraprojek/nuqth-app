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
use App\Support\Koperasi\Persediaan;
use Illuminate\Support\Carbon;

/**
 * Stok opname: samakan stok buku dengan hitung fisik; selisih dinilai harga pokok dan dijurnal ke Beban Selisih Persediaan. R2.
 *
 * Input: produk_id, stok_fisik, tanggal?, keterangan?
 */
final class OpnameStok extends Action
{
    use CakupanOutlet;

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

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehOutletDari($actor, 'produk', self::id($input, 'produk_id'));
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
        $p = Persediaan::kunci([(int) $input['produk_id']])->firstOrFail();
        $outlet = Outlet::query()->withoutGlobalScopes()->findOrFail($p->outlet_id);
        $sebelum = $p->stok;
        $selisihQty = (int) $input['stok_fisik'] - $sebelum;

        if ($outlet->tipe !== 'barang') {
            return ActionResult::rejected('Outlet jasa tidak memiliki stok.');
        }

        $tanggal = (string) ($input['tanggal'] ?? Carbon::today()->toDateString());
        $m = Persediaan::sesuaikan($p, (int) $input['stok_fisik'], $tanggal, ['keterangan' => $input['keterangan'] ?? 'Stok opname']);

        if ($m === null) {
            return ActionResult::ok(data: ['selisih' => 0], message: "Stok {$p->nama} sesuai; tidak ada penyesuaian.");
        }

        $nilai = $m->nilai;

        if ($nilai !== 0) {
            $jurnal = $this->poster->posting(Koperasi::selisihOpname(PetaAkun::muat(), $tanggal, $outlet->unit_id, $nilai,
                "Opname {$p->nama}: selisih {$selisihQty} {$p->satuan}", $m->id));
            $m->forceFill(['jurnal_id' => $jurnal->id])->save();
        }

        return ActionResult::ok(data: ['selisih' => $selisihQty, 'nilai' => $nilai], subject: $p, before: ['stok' => $sebelum], after: ['stok' => $p->stok],
            message: "Opname {$p->nama}: selisih {$selisihQty} ({$this->tanda($nilai)}".Rupiah::format(abs($nilai)).').');
    }

    private function tanda(int $nilai): string
    {
        return $nilai < 0 ? '−' : '+';
    }
}
