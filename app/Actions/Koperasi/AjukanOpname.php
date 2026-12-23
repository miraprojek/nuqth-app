<?php

namespace App\Actions\Koperasi;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusKoperasi;
use App\Models\KoperasiOpname;
use App\Queries\Koperasi\IsiOpname;

/**
 * Kunci hitungan dan kirim ke pengesah (D-208). R1.
 *
 * Input: id
 */
final class AjukanOpname extends Action
{
    use CakupanOutlet;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Ajukan hasil opname';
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
        return ['id' => ['required', 'integer', 'exists:koperasi_opname,id']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $o = KoperasiOpname::query()->withoutGlobalScopes(['unit'])->lockForUpdate()->findOrFail((int) $input['id']);

        if ($o->status !== StatusKoperasi::Hitung) {
            return ActionResult::rejected("Opname {$o->nomor} tidak sedang dihitung.");
        }

        $n = $o->item()->count();
        $ulang = $o->item()->where('hitung_ulang', true)->count();

        if ($n === 0 || $ulang > 0) {
            return ActionResult::rejected($n === 0 ? 'Belum ada barang yang dihitung.' : "{$ulang} barang harus dihitung ulang karena stoknya berubah.");
        }

        $belum = IsiOpname::belum($o);
        $o->forceFill(['status' => StatusKoperasi::Diajukan, 'diajukan_oleh' => $actor->userId])->save();

        return ActionResult::ok(data: ['id' => $o->id, 'dihitung' => $n, 'belum' => $belum], subject: $o, before: ['status' => 'hitung'], after: ['status' => 'diajukan', 'dihitung' => $n, 'belum_dihitung' => $belum],
            message: "Opname {$o->nomor} diajukan: {$n} barang dihitung".($belum > 0 ? ", {$belum} belum dihitung dan tidak berubah" : '').'.');
    }
}
