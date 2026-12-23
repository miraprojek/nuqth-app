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
use App\Models\Penjualan;
use App\Models\Santri;
use App\Support\Keuangan\KartuSantri;
use App\Support\Keuangan\Penomoran;
use App\Support\Keuangan\SaldoSantri;
use App\Support\Koperasi\Persediaan;
use App\Support\Koperasi\PinBelanja;
use App\Support\Koperasi\ShiftKasir;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Transaksi kasir POS (⚙ koperasi, D-091). Santri dikenali dari kartu RFID/QR/NIS. Bayar saldo: wajib santri,
 * saldo cukup, dan tidak melampaui batas belanja harian. Bayar tunai: uang diterima ≥ total. Stok barang berkurang
 * dengan harga pokok rata-rata; jasa tanpa stok. R2.
 *
 * Input: outlet_id, metode (saldo|tunai), item: [{produk_id, qty}], kode_kartu?, santri_id?, uang_diterima?,
 *        kunci? (idempoten: klik/kirim ulang dengan kunci sama = satu transaksi), pin_belanja? (bayar saldo)
 */
final class CatatPenjualan extends Action
{
    use CakupanOutlet;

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
        return parent::authorize($actor, $input) && $this->bolehOutlet($actor, self::id($input, 'outlet_id'));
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
            'kunci' => ['nullable', 'string', 'max:64'],
            // Bentuk tidak diperiksa di sini: PIN yang salah format pun harus dihitung sebagai percobaan salah.
            'pin_belanja' => ['nullable', 'string', 'max:20'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        // Outlet dikunci dulu: kirim ulang yang serentak menunggu, lalu menemukan transaksi pertamanya.
        $outlet = ShiftKasir::kunciOutlet((int) $input['outlet_id']);
        $saldo = $input['metode'] === 'saldo';
        $santri = $this->santri($input);
        $ulang = filled($input['kunci'] ?? null) ? Penjualan::query()->withoutGlobalScopes()->with('item')->where('kunci', $input['kunci'])->first() : null;

        if ($ulang !== null) {
            return $this->ulangi($ulang, $input, $santri);
        }

        $shift = ShiftKasir::terbuka($outlet->id);

        if ($shift === null && app(Settings::class)->get('koperasi.wajib_shift')) {
            return ActionResult::rejected('Buka shift kasir dulu sebelum menjual.');
        }

        if ($shift !== null && ! $actor->isSystem() && $shift->kasir_id !== $actor->userId) {
            return ActionResult::rejected("Shift {$shift->nomor} di outlet ini dipegang ".($shift->kasir->name ?? 'kasir lain').'. Hanya kasir itu yang bisa menjual.');
        }

        if ($saldo && $santri === null) {
            throw ValidationException::withMessages(['kode_kartu' => 'Kartu/QR '.istilah('santri').' tidak dikenali. Pembayaran saldo memerlukan kartu aktif.']);
        }

        // PIN salah = ditolak tanpa exception, supaya hitungan salahnya tersimpan.
        if ($saldo && ($tolak = PinBelanja::periksa($santri->id, $input['pin_belanja'] ?? null)) !== null) {
            return ActionResult::rejected($tolak);
        }

        $tanggal = Carbon::today()->toDateString();
        $baris = [];
        $total = 0;
        $hpp = 0;

        $produk = Persediaan::kunci(array_map(fn (array $it): int => (int) $it['produk_id'], array_values((array) $input['item'])));

        foreach ((array) $input['item'] as $i => $it) {
            $p = $produk->get((int) $it['produk_id']) ?? throw ValidationException::withMessages(["item.{$i}.produk_id" => 'Produk tidak ditemukan.']);
            $qty = (int) $it['qty'];

            if ($p->outlet_id !== $outlet->id || ! $p->is_aktif) {
                throw ValidationException::withMessages(["item.{$i}.produk_id" => "{$p->nama} tidak dijual di outlet ini."]);
            }

            if ($outlet->tipe === 'barang' && $qty > $p->stok) {
                throw ValidationException::withMessages(["item.{$i}.qty" => "Stok {$p->nama} tinggal {$p->stok}."]);
            }

            $subtotal = $qty * $p->harga_jual;
            $hppItem = $outlet->tipe === 'barang' ? Persediaan::nilaiKeluar($p, $qty) : 0;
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
            'kunci' => $input['kunci'] ?? null, 'outlet_id' => $outlet->id, 'santri_id' => $santriKunci?->id, 'tanggal' => $tanggal, 'metode' => $input['metode'],
            'total' => $total, 'total_hpp' => $hpp, 'uang_diterima' => $saldo ? 0 : $uang, 'status' => StatusDokumen::Selesai, 'kasir_id' => $actor->userId, 'shift_id' => $shift?->id,
        ]);

        foreach ($baris as [$p, $qty, $subtotal, $hppItem]) {
            $pj->item()->create(['produk_id' => $p->id, 'nama' => $p->nama, 'qty' => $qty, 'harga' => $p->harga_jual, 'subtotal' => $subtotal, 'hpp' => $hppItem]);

            if ($outlet->tipe === 'barang') {
                Persediaan::keluar($p, $qty, 'penjualan', $tanggal, ['referensi_type' => 'penjualan', 'referensi_id' => $pj->id]);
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

    /**
     * Kunci sudah dipakai: isi sama → kembalikan transaksi pertama; isi berbeda → tolak.
     *
     * @param  array<string, mixed>  $input
     */
    private function ulangi(Penjualan $p, array $input, ?Santri $santri): ActionResult
    {
        $isi = collect((array) $input['item'])->mapWithKeys(fn (array $it): array => [(int) $it['produk_id'] => (int) $it['qty']])->sortKeys()->all();
        $sama = $p->outlet_id === (int) $input['outlet_id'] && $p->metode === $input['metode'] && $p->santri_id === $santri?->id
            && $p->item->pluck('qty', 'produk_id')->sortKeys()->all() === $isi;

        if (! $sama) {
            return ActionResult::rejected("Transaksi sebelumnya sudah tercatat ({$p->nomor}). Muat ulang halaman kasir sebelum mencatat transaksi baru.");
        }

        return ActionResult::ok(
            data: ['id' => $p->id, 'nomor' => $p->nomor, 'total' => $p->total, 'kembalian' => $p->metode === 'saldo' ? 0 : $p->uang_diterima - $p->total,
                'santri' => $santri === null ? null : KartuSantri::ringkas($santri, Carbon::today()->toDateString())],
            message: "Transaksi {$p->nomor} sudah tercatat.",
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
