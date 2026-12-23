<?php

namespace App\Actions\Koperasi;

use App\Accounting\JurnalPoster;
use App\Accounting\PetaAkun;
use App\Accounting\PostingRules\Koperasi;
use App\Accounting\Rupiah;
use App\Accounting\UtangUsaha;
use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\Dana;
use App\Enums\StatusDokumen;
use App\Enums\StatusKoperasi;
use App\Models\KoperasiPo;
use App\Models\KoperasiTerima;
use App\Models\Utang;
use App\Support\Keuangan\Penomoran;
use App\Support\Koperasi\Persediaan;
use App\Support\Koperasi\ShiftKasir;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Terima barang dari PO, boleh bertahap (D-207). Harga mengikuti PO yang sudah disetujui. Satu penerimaan = satu jurnal: kas, atau utang usaha yang dilunasi lewat BayarUtang. R2.
 *
 * Input: po_id, tanggal?, no_faktur?, cara_bayar (kas|utang), akun_kas_id?, jatuh_tempo? (wajib bila utang), kunci?, item [{id (baris PO), qty}]
 */
final class TerimaBarang extends Action
{
    use CakupanOutlet;

    public function __construct(private readonly JurnalPoster $poster, private readonly UtangUsaha $utang) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Terima barang pesanan';
    }

    public function permission(): string
    {
        return 'koperasi.po';
    }

    public function feature(): string
    {
        return 'koperasi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehOutletDari($actor, 'koperasi_po', self::id($input, 'po_id'));
    }

    public function rules(array $input): array
    {
        return [
            'po_id' => ['required', 'integer', 'exists:koperasi_po,id'],
            'tanggal' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'no_faktur' => ['nullable', 'string', 'max:60'],
            'cara_bayar' => ['required', Rule::in(['kas', 'utang'])],
            'akun_kas_id' => ['nullable', 'integer', Rule::exists('akun', 'id')->where('is_kas_bank', true)->where('is_header', false)->where('is_aktif', true)],
            'jatuh_tempo' => ['nullable', 'required_if:cara_bayar,utang', 'date_format:Y-m-d', 'after_or_equal:'.($input['tanggal'] ?? 'today')],
            'kunci' => ['nullable', 'string', 'max:64'],
            'item' => ['required', 'array', 'min:1'],
            'item.*.id' => ['required', 'integer', 'distinct', Rule::exists('koperasi_po_item', 'id')->where('koperasi_po_id', $input['po_id'] ?? 0)],
            'item.*.qty' => ['required', 'integer', 'min:0', 'max:100000'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        // Urutan kunci sama dengan kasir: outlet, lalu PO, lalu produk.
        $outlet = ShiftKasir::kunciOutlet((int) DB::table('koperasi_po')->where('id', $input['po_id'])->value('outlet_id'));
        $po = KoperasiPo::query()->withoutGlobalScopes(['unit'])->with('vendor')->lockForUpdate()->findOrFail((int) $input['po_id']);
        $ulang = filled($input['kunci'] ?? null) ? KoperasiTerima::query()->withoutGlobalScopes()->where('kunci', $input['kunci'])->first() : null;

        if ($ulang !== null) {
            return $ulang->koperasi_po_id === $po->id
                ? ActionResult::ok(data: ['id' => $ulang->id, 'nomor' => $ulang->nomor], message: "Penerimaan {$ulang->nomor} sudah tercatat.")
                : ActionResult::rejected('Kunci penerimaan sudah dipakai. Muat ulang halaman.');
        }

        if (! in_array($po->status, [StatusKoperasi::Dipesan, StatusKoperasi::Sebagian], true)) {
            return ActionResult::rejected("Pesanan {$po->nomor} belum dipesan atau sudah selesai.");
        }

        $tanggal = (string) ($input['tanggal'] ?? Carbon::today()->toDateString());
        $qty = collect((array) $input['item'])->mapWithKeys(fn (array $i): array => [(int) $i['id'] => (int) $i['qty']])->filter();
        $baris = $po->item()->whereKey($qty->keys()->all())->lockForUpdate()->get();

        if ($baris->isEmpty()) {
            throw ValidationException::withMessages(['item' => 'Isi jumlah barang yang diterima.']);
        }

        foreach ($baris as $b) {
            if ($qty[$b->id] > $b->qty_pesan - $b->qty_terima) {
                throw ValidationException::withMessages(['item' => "Penerimaan {$b->nama} melebihi sisa pesanan (".($b->qty_pesan - $b->qty_terima).').']);
            }
        }

        $total = (int) $baris->sum(fn ($b): int => $qty[$b->id] * $b->harga);
        $utang = $input['cara_bayar'] === 'utang';
        $akunKas = (int) ($input['akun_kas_id'] ?? $outlet->akun_kas_id);

        if (! $utang) {
            ShiftKasir::pastikanBukanLaci($outlet, $akunKas, 'akun_kas_id');
        }

        $t = KoperasiTerima::query()->create([
            'nomor' => Penomoran::berikut('koperasi_terima', 'TB-'.Carbon::parse($tanggal)->format('Ym').'-'), 'kunci' => $input['kunci'] ?? null, 'unit_id' => $outlet->unit_id, 'koperasi_po_id' => $po->id,
            'tanggal' => $tanggal, 'no_faktur' => $input['no_faktur'] ?? null, 'cara_bayar' => $input['cara_bayar'], 'total' => $total, 'status' => StatusKoperasi::Diterima,
        ]);
        $produk = Persediaan::kunci($baris->pluck('produk_id')->all());

        foreach ($baris as $b) {
            $nilai = $qty[$b->id] * $b->harga;
            $t->item()->create(['koperasi_po_item_id' => $b->id, 'produk_id' => $b->produk_id, 'qty' => $qty[$b->id], 'harga' => $b->harga, 'nilai' => $nilai]);
            Persediaan::masuk($produk->get($b->produk_id) ?? throw new \LogicException("Produk {$b->produk_id} tidak ditemukan."), $qty[$b->id], $nilai, 'pembelian', $tanggal,
                ['referensi_type' => 'koperasi_terima', 'referensi_id' => $t->id, 'keterangan' => "{$t->nomor} dari {$po->nomor}"]);
            $b->forceFill(['qty_terima' => $b->qty_terima + $qty[$b->id]])->save();
        }

        $peta = PetaAkun::muat();
        $ket = "Terima barang {$t->nomor} ({$po->nomor}) — {$po->vendor->nama}";

        if ($utang) {
            $u = $this->utang->posting(Utang::query()->create([
                'nomor' => Penomoran::berikut('utang', 'UT-'.Carbon::parse($tanggal)->format('Ym').'-'), 'vendor_id' => $po->vendor_id, 'unit_id' => $outlet->unit_id, 'tanggal' => $tanggal,
                'jatuh_tempo' => $input['jatuh_tempo'], 'no_faktur' => $input['no_faktur'] ?? null, 'keterangan' => mb_substr($ket, 0, 255), 'akun_debit_id' => $peta->id(PetaAkun::PERSEDIAAN),
                'dana' => Dana::TanpaPembatasan, 'jumlah' => $total, 'kena_pph23' => false, 'status' => StatusDokumen::Belum,
            ]));
            $t->forceFill(['utang_id' => $u->id, 'jurnal_id' => $u->jurnal_id])->save();
        } else {
            $jurnal = $this->poster->posting(Koperasi::pembelianStok($peta, $tanggal, $outlet->unit_id, $akunKas, $total, $ket, $t->id, 'koperasi_terima'));
            $t->forceFill(['jurnal_id' => $jurnal->id])->save();
        }

        $sebelum = $po->status->value;
        $po->forceFill(['status' => $po->item()->whereColumn('qty_terima', '<', 'qty_pesan')->exists() ? StatusKoperasi::Sebagian : StatusKoperasi::Diterima])->save();

        return ActionResult::ok(data: ['id' => $t->id, 'nomor' => $t->nomor, 'total' => $total, 'utang_id' => $t->utang_id, 'status_po' => $po->status->value], subject: $t, before: ['status_po' => $sebelum],
            after: ['nomor' => $t->nomor, 'po' => $po->nomor, 'total' => $total, 'cara_bayar' => $t->cara_bayar, 'status_po' => $po->status->value],
            message: "Barang {$po->nomor} diterima (".Rupiah::format($total).($utang ? ', dicatat sebagai utang' : '').'). '.$po->status->getLabel().'.');
    }
}
