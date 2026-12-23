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
use App\Support\Koperasi\Persediaan;
use App\Support\Koperasi\ShiftKasir;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Pembelian stok barang: harga pokok rata-rata tertimbang, jurnal D Persediaan / K Kas. R2.
 * Untuk belanja tunai kecil; pembelian tempo lewat Pesanan Barang supaya tercatat di daftar utang (D-205).
 *
 * Input: produk_id, qty, harga_satuan, akun_kredit_id?, tanggal?, keterangan?
 */
final class BeliStok extends Action
{
    use CakupanOutlet;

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

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehOutletDari($actor, 'produk', self::id($input, 'produk_id'));
    }

    public function rules(array $input): array
    {
        return [
            'produk_id' => ['required', 'integer', 'exists:produk,id'],
            'qty' => ['required', 'integer', 'min:1', 'max:100000'],
            'harga_satuan' => ['required', 'integer', 'min:1'],
            'akun_kredit_id' => ['nullable', 'integer', Rule::exists('akun', 'id')->where('is_kas_bank', true)->where('is_header', false)],
            'tanggal' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $outlet = ShiftKasir::kunciOutlet((int) DB::table('produk')->where('id', $input['produk_id'])->value('outlet_id'));
        $p = Persediaan::kunci([(int) $input['produk_id']])->firstOrFail();

        if ($outlet->tipe !== 'barang') {
            return ActionResult::rejected('Outlet jasa tidak memiliki stok.');
        }

        $akunKredit = (int) ($input['akun_kredit_id'] ?? $outlet->akun_kas_id);
        ShiftKasir::pastikanBukanLaci($outlet, $akunKredit, 'akun_kredit_id');
        $qty = (int) $input['qty'];
        $harga = (int) $input['harga_satuan'];
        $nilai = $qty * $harga;
        $tanggal = (string) ($input['tanggal'] ?? Carbon::today()->toDateString());
        $sebelum = ['stok' => $p->stok, 'harga_pokok' => $p->harga_pokok];

        $m = Persediaan::masuk($p, $qty, $nilai, 'pembelian', $tanggal, ['keterangan' => $input['keterangan'] ?? null]);
        $jurnal = $this->poster->posting(Koperasi::pembelianStok(PetaAkun::muat(), $tanggal, $outlet->unit_id, $akunKredit,
            $nilai, "Pembelian {$p->nama} {$qty} {$p->satuan} ({$outlet->nama})", $m->id));
        $m->forceFill(['jurnal_id' => $jurnal->id])->save();

        return ActionResult::ok(data: ['id' => $m->id, 'stok' => $p->stok, 'harga_pokok' => $p->harga_pokok], subject: $p, before: $sebelum,
            after: ['stok' => $p->stok, 'harga_pokok' => $p->harga_pokok], message: "Stok {$p->nama} +{$qty} (".Rupiah::format($nilai).').');
    }
}
