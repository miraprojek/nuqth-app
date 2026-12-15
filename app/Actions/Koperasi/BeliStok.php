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
use Illuminate\Validation\Rule;

/**
 * Pembelian stok barang: harga pokok rata-rata tertimbang, jurnal D Persediaan / K Kas (atau Utang Usaha). R2.
 *
 * Input: produk_id, qty, harga_satuan, akun_kredit_id?, tanggal?, keterangan?
 */
final class BeliStok extends Action
{
    public function __construct(private readonly JurnalPoster $poster) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Beli stok koperasi';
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
            'qty' => ['required', 'integer', 'min:1', 'max:100000'],
            'harga_satuan' => ['required', 'integer', 'min:1'],
            'akun_kredit_id' => ['nullable', 'integer', Rule::exists('akun', 'id')->where('is_header', false)],
            'tanggal' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $p = Produk::query()->lockForUpdate()->findOrFail((int) $input['produk_id']);
        $outlet = Outlet::query()->findOrFail($p->outlet_id);

        if ($outlet->tipe !== 'barang') {
            return ActionResult::rejected('Outlet jasa tidak memiliki stok.');
        }

        $qty = (int) $input['qty'];
        $harga = (int) $input['harga_satuan'];
        $nilai = $qty * $harga;
        $tanggal = (string) ($input['tanggal'] ?? Carbon::today()->toDateString());
        $sebelum = ['stok' => $p->stok, 'harga_pokok' => $p->harga_pokok];
        $hppBaru = intdiv($p->stok * $p->harga_pokok + $nilai, $p->stok + $qty);

        $m = StokMutasi::query()->create(['produk_id' => $p->id, 'tanggal' => $tanggal, 'jenis' => 'pembelian', 'qty' => $qty, 'harga_pokok' => $harga,
            'nilai' => $nilai, 'keterangan' => $input['keterangan'] ?? null]);
        $jurnal = $this->poster->posting(Koperasi::pembelianStok(PetaAkun::muat(), $tanggal, $outlet->unit_id, (int) ($input['akun_kredit_id'] ?? $outlet->akun_kas_id),
            $nilai, "Pembelian {$p->nama} {$qty} {$p->satuan} ({$outlet->nama})", $m->id));
        $m->forceFill(['jurnal_id' => $jurnal->id])->save();
        $p->forceFill(['stok' => $p->stok + $qty, 'harga_pokok' => $hppBaru])->save();

        return ActionResult::ok(data: ['id' => $m->id, 'stok' => $p->stok, 'harga_pokok' => $hppBaru], subject: $p, before: $sebelum,
            after: ['stok' => $p->stok, 'harga_pokok' => $hppBaru], message: "Stok {$p->nama} +{$qty} (".Rupiah::format($nilai).').');
    }
}
