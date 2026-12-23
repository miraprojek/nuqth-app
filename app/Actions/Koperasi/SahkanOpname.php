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
use App\Enums\StatusKoperasi;
use App\Models\KoperasiOpname;
use App\Models\KoperasiOpnameItem;
use App\Queries\Koperasi\IsiOpname;
use App\Support\Koperasi\Persediaan;
use Illuminate\Support\Carbon;

/**
 * Sahkan opname oleh orang yang tidak ikut menghitung (D-208): stok disesuaikan dan selisih dijurnal sekali. Barang yang stoknya berubah sejak dihitung wajib dihitung ulang. R2.
 *
 * Input: id, setujui (bool), catatan? (wajib bila dikembalikan)
 */
final class SahkanOpname extends Action
{
    use CakupanOutlet;

    public function __construct(private readonly JurnalPoster $poster) {}

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Sahkan stock opname';
    }

    public function permission(): string
    {
        return 'koperasi.opname_sahkan';
    }

    public function feature(): string
    {
        return 'koperasi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehOutletDari($actor, 'koperasi_opname', self::id($input, 'id'));
    }

    public function rules(array $input): array
    {
        return [
            'id' => ['required', 'integer', 'exists:koperasi_opname,id'],
            'setujui' => ['required', 'boolean'],
            'catatan' => ['nullable', 'required_if:setujui,false,0', 'string', 'min:5', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $o = KoperasiOpname::query()->withoutGlobalScopes(['unit'])->lockForUpdate()->findOrFail((int) $input['id']);

        if ($o->status !== StatusKoperasi::Diajukan) {
            return ActionResult::rejected("Opname {$o->nomor} tidak sedang menunggu pengesahan.");
        }

        $item = $o->item()->with('produk')->get();

        if ($actor->userId === null || in_array($actor->userId, [$o->created_by, $o->diajukan_oleh, ...$item->pluck('dihitung_oleh')->all()], true)) {
            return ActionResult::rejected('Opname harus disahkan orang yang tidak ikut menghitung atau mengajukan.');
        }

        if (! $input['setujui']) {
            $o->forceFill(['status' => StatusKoperasi::Hitung, 'catatan' => $input['catatan']])->save();

            return ActionResult::ok(data: ['id' => $o->id, 'status' => 'hitung'], subject: $o, before: ['status' => 'diajukan'], after: ['status' => 'hitung', 'catatan' => $input['catatan']], message: "Opname {$o->nomor} dikembalikan untuk dihitung ulang.");
        }

        $produk = Persediaan::kunci($item->pluck('produk_id')->all());
        $berubah = $item->filter(fn (KoperasiOpnameItem $i): bool => $produk->get($i->produk_id)?->stok !== $i->stok_buku);

        if ($berubah->isNotEmpty()) {
            // Penandaan harus tersimpan, jadi ditolak tanpa exception.
            KoperasiOpnameItem::query()->whereKey($berubah->modelKeys())->update(['hitung_ulang' => true]);
            $o->forceFill(['status' => StatusKoperasi::Hitung])->save();

            return ActionResult::rejected('Stok berubah sejak dihitung: '.$berubah->take(5)->map(fn (KoperasiOpnameItem $i): string => $i->produk->nama)->implode(', ').($berubah->count() > 5 ? ', dan lainnya' : '').'. Hitung ulang barang itu, lalu ajukan lagi.');
        }

        $tanggal = Carbon::today()->toDateString();
        $total = 0;

        foreach ($item as $i) {
            $m = Persediaan::sesuaikan($produk->get($i->produk_id) ?? throw new \LogicException("Produk {$i->produk_id} tidak ditemukan."), $i->stok_fisik, $tanggal,
                ['referensi_type' => 'koperasi_opname', 'referensi_id' => $o->id, 'keterangan' => "Opname {$o->nomor}"]);
            $i->forceFill(['nilai' => $m->nilai ?? 0])->save();
            $total += $i->nilai;
        }

        $jurnal = $total === 0 ? null : $this->poster->posting(Koperasi::selisihOpname(PetaAkun::muat(), $tanggal, $o->unit_id, $total, "Stock opname {$o->nomor}", $o->id, 'koperasi_opname'));
        $o->forceFill(['status' => StatusKoperasi::Disahkan, 'kunci_aktif' => null, 'disahkan_oleh' => $actor->userId, 'disahkan_at' => now(), 'nilai_selisih' => $total, 'jurnal_id' => $jurnal?->id])->save();
        $o->forceFill(['data' => IsiOpname::beku($o, $jurnal?->nomor)])->save();

        return ActionResult::ok(data: ['id' => $o->id, 'nilai_selisih' => $total, 'jurnal' => $jurnal?->nomor], subject: $o, before: ['status' => 'diajukan'], after: ['status' => 'disahkan', 'nilai_selisih' => $total, 'jurnal' => $jurnal?->nomor],
            message: "Opname {$o->nomor} disahkan. Selisih ".($total < 0 ? 'kurang ' : ($total > 0 ? 'lebih ' : '')).Rupiah::format(abs($total)).'.');
    }
}
