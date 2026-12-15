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
use App\Enums\StatusDokumen;
use App\Models\Outlet;
use App\Models\Penjualan;
use App\Models\Produk;
use App\Models\Santri;
use App\Models\StokMutasi;
use App\Support\AksesUnit;
use App\Support\Keuangan\KartuSantri;
use App\Support\Keuangan\Penomoran;
use App\Support\Keuangan\SaldoSantri;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Transaksi kasir POS (⚙ koperasi, D-091). Santri dikenali dari kartu RFID/QR/NIS. Bayar saldo: wajib santri,
 * saldo cukup, dan tidak melampaui batas belanja harian. Bayar tunai: uang diterima ≥ total. Stok barang berkurang
 * dengan harga pokok rata-rata; jasa tanpa stok. R2.
 *
 * Input: outlet_id, metode (saldo|tunai), item: [{produk_id, qty}], kode_kartu?, santri_id?, uang_diterima?
 */
final class CatatPenjualan extends Action
{
    public function __construct(private readonly JurnalPoster $poster) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Transaksi kasir koperasi';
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
        if (! parent::authorize($actor, $input)) {
            return false;
        }

        $unitId = Outlet::query()->whereKey(self::id($input, 'outlet_id'))->value('unit_id');

        return $unitId === null || AksesUnit::boleh($actor, (int) $unitId);
    }

    public function rules(array $input): array
    {
        return [
            'outlet_id' => ['required', 'integer', Rule::exists('outlet', 'id')->where('is_aktif', true)],
            'metode' => ['required', Rule::in(['saldo', 'tunai'])],
            'item' => ['required', 'array', 'min:1', 'max:50'],
            'item.*.produk_id' => ['required', 'integer', 'distinct', 'exists:produk,id'],
            'item.*.qty' => ['required', 'integer', 'min:1', 'max:1000'],
            'kode_kartu' => ['nullable', 'string', 'max:64'],
            'santri_id' => ['nullable', 'integer', 'exists:santri,id'],
            'uang_diterima' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $outlet = Outlet::query()->findOrFail((int) $input['outlet_id']);
        $saldo = $input['metode'] === 'saldo';
        $santri = $this->santri($input);

        if ($saldo && $santri === null) {
            throw ValidationException::withMessages(['kode_kartu' => 'Kartu/QR '.istilah('santri').' tidak dikenali. Pembayaran saldo memerlukan kartu aktif.']);
        }

        $tanggal = Carbon::today()->toDateString();
        $baris = [];
        $total = 0;
        $hpp = 0;

        foreach ((array) $input['item'] as $i => $it) {
            $p = Produk::query()->lockForUpdate()->findOrFail((int) $it['produk_id']);
            $qty = (int) $it['qty'];

            if ($p->outlet_id !== $outlet->id || ! $p->is_aktif) {
                throw ValidationException::withMessages(["item.{$i}.produk_id" => "{$p->nama} tidak dijual di outlet ini."]);
            }

            if ($outlet->tipe === 'barang' && $qty > $p->stok) {
                throw ValidationException::withMessages(["item.{$i}.qty" => "Stok {$p->nama} tinggal {$p->stok}."]);
            }

            $subtotal = $qty * $p->harga_jual;
            $hppItem = $outlet->tipe === 'barang' ? $qty * $p->harga_pokok : 0;
            $baris[] = [$p, $qty, $subtotal, $hppItem];
            $total += $subtotal;
            $hpp += $hppItem;
        }

        $santriKunci = $santri === null ? null : Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->lockForUpdate()->findOrFail($santri->id);

        if ($saldo) {
            $sisa = SaldoSantri::sisaBatas($santriKunci->id, $tanggal);

            if ($sisa !== null && $total > $sisa) {
                throw ValidationException::withMessages(['item' => 'Melebihi batas belanja harian; sisa hari ini '.Rupiah::format($sisa).'.']);
            }

            if ($total > SaldoSantri::saldo($santriKunci->id)) {
                throw ValidationException::withMessages(['item' => 'Saldo tidak cukup ('.Rupiah::format(SaldoSantri::saldo($santriKunci->id)).').']);
            }
        }

        $uang = (int) ($input['uang_diterima'] ?? $total);

        if (! $saldo && $uang < $total) {
            throw ValidationException::withMessages(['uang_diterima' => 'Uang diterima kurang dari total '.Rupiah::format($total).'.']);
        }

        $pj = Penjualan::query()->create([
            'nomor' => Penomoran::berikut('penjualan', $outlet->kode.'-'.Carbon::parse($tanggal)->format('ymd').'-', 4),
            'outlet_id' => $outlet->id, 'santri_id' => $santriKunci?->id, 'tanggal' => $tanggal, 'metode' => $input['metode'],
            'total' => $total, 'total_hpp' => $hpp, 'uang_diterima' => $saldo ? 0 : $uang, 'status' => StatusDokumen::Selesai, 'kasir_id' => $actor->userId,
        ]);

        foreach ($baris as [$p, $qty, $subtotal, $hppItem]) {
            $pj->item()->create(['produk_id' => $p->id, 'nama' => $p->nama, 'qty' => $qty, 'harga' => $p->harga_jual, 'subtotal' => $subtotal, 'hpp' => $hppItem]);

            if ($outlet->tipe === 'barang') {
                $p->forceFill(['stok' => $p->stok - $qty])->save();
                StokMutasi::query()->create(['produk_id' => $p->id, 'tanggal' => $tanggal, 'jenis' => 'penjualan', 'qty' => -$qty, 'harga_pokok' => $p->harga_pokok, 'nilai' => -$hppItem,
                    'referensi_type' => 'penjualan', 'referensi_id' => $pj->id]);
            }
        }

        $unitId = $outlet->unit_id ?? $santriKunci?->unit_id;
        $jurnal = $this->poster->posting(Koperasi::penjualan(PetaAkun::muat(), $tanggal, $unitId, $saldo ? null : $outlet->akun_kas_id, $total, $hpp,
            "Penjualan {$pj->nomor} ({$outlet->nama})".($santriKunci ? " — {$santriKunci->nama}" : ''), $pj->id, $santriKunci?->id));
        $pj->forceFill(['jurnal_id' => $jurnal->id])->save();

        if ($saldo) {
            SaldoSantri::mutasi($santriKunci->id, $santriKunci->unit_id, $tanggal, 'belanja', -$total, 'penjualan', $pj->id, $jurnal->id);
        }

        $info = $santriKunci === null ? null : KartuSantri::ringkas($santriKunci, $tanggal);

        return ActionResult::ok(
            data: ['id' => $pj->id, 'nomor' => $pj->nomor, 'total' => $total, 'kembalian' => $saldo ? 0 : $uang - $total, 'santri' => $info],
            subject: $pj, before: [], after: ['nomor' => $pj->nomor, 'metode' => $pj->metode, 'total' => $total, 'item' => count($baris)],
            message: "Transaksi {$pj->nomor} ".Rupiah::format($total).' berhasil.'.($info ? ' Sisa saldo '.Rupiah::format($info['saldo']).'.' : ''),
        );
    }

    /** @param  array<string, mixed>  $input */
    private function santri(array $input): ?Santri
    {
        if (filled($input['kode_kartu'] ?? null)) {
            return KartuSantri::cari((string) $input['kode_kartu']);
        }

        $id = self::id($input, 'santri_id');

        return $id === null ? null : Santri::query()->withoutGlobalScopes(['unit', 'kelas'])->find($id);
    }
}
