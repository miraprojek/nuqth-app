<?php

namespace App\Actions\Koperasi;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusKoperasi;
use App\Models\KoperasiOpname;
use App\Models\KoperasiOpnameItem;
use App\Support\Koperasi\Persediaan;

/**
 * Catat hitungan fisik satu produk; stok buku difoto pada saat itu juga (D-208). R1.
 *
 * Input: id (opname), produk_id, stok_fisik, catatan?
 */
final class CatatHitungan extends Action
{
    use CakupanOutlet;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Catat hitungan opname';
    }

    public function permission(): string
    {
        return 'koperasi.opname';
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
            'produk_id' => ['required', 'integer', 'exists:produk,id'],
            'stok_fisik' => ['required', 'integer', 'min:0', 'max:1000000'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $o = KoperasiOpname::query()->withoutGlobalScopes(['unit'])->lockForUpdate()->findOrFail((int) $input['id']);

        if ($o->status !== StatusKoperasi::Hitung) {
            return ActionResult::rejected("Opname {$o->nomor} tidak sedang dihitung.");
        }

        $p = Persediaan::kunci([(int) $input['produk_id']])->firstOrFail();

        if ($p->outlet_id !== $o->outlet_id) {
            return ActionResult::rejected('Produk ini bukan milik outlet yang sedang diopname.');
        }

        $i = KoperasiOpnameItem::query()->firstOrNew(['koperasi_opname_id' => $o->id, 'produk_id' => $p->id]);
        $sebelum = $i->exists ? ['stok_buku' => $i->stok_buku, 'stok_fisik' => $i->stok_fisik] : [];
        $i->fill(['stok_buku' => $p->stok, 'stok_fisik' => (int) $input['stok_fisik'], 'hitung_ulang' => false, 'catatan' => $input['catatan'] ?? null, 'dihitung_oleh' => $actor->userId, 'dihitung_at' => now()])->save();
        $selisih = $i->stok_fisik - $i->stok_buku;

        return ActionResult::ok(data: ['id' => $i->id, 'stok_buku' => $i->stok_buku, 'selisih' => $selisih], subject: $o, before: $sebelum, after: ['produk' => $p->nama, 'stok_buku' => $i->stok_buku, 'stok_fisik' => $i->stok_fisik],
            message: $selisih === 0 ? "{$p->nama}: cocok ({$i->stok_fisik})." : "{$p->nama}: ".($selisih < 0 ? 'kurang ' : 'lebih ').abs($selisih)." {$p->satuan}.");
    }
}
