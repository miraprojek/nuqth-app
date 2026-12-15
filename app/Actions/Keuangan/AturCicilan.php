<?php

namespace App\Actions\Keuangan;

use App\Accounting\Rupiah;
use App\Actions\Action;
use App\Actions\Concerns\CakupanUnit;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusTagihan;
use App\Models\Tagihan;
use App\Models\TagihanCicilan;
use Illuminate\Validation\ValidationException;

/**
 * Jadwal cicilan sebuah tagihan (SPEC §6.11). Cicilan = rencana jatuh tempo (bukan transaksi), sehingga
 * dapat diatur ulang; Σ cicilan wajib = jumlah tagihan − potongan. Umur piutang memakai jatuh tempo cicilan. R1.
 *
 * Input: tagihan_id, cicilan[{jumlah, jatuh_tempo}] (2–12 baris)
 */
final class AturCicilan extends Action
{
    use CakupanUnit;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Atur cicilan tagihan';
    }

    public function permission(): string
    {
        return 'tagihan.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehUnitTarget($actor, Tagihan::class, self::id($input, 'tagihan_id'));
    }

    public function rules(array $input): array
    {
        return [
            'tagihan_id' => ['required', 'integer', 'exists:tagihan,id,deleted_at,NULL'],
            'cicilan' => ['required', 'array', 'min:2', 'max:12'],
            'cicilan.*.jumlah' => ['required', 'integer', 'min:1'],
            'cicilan.*.jatuh_tempo' => ['required', 'date_format:Y-m-d'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $tagihan = Tagihan::query()->withoutGlobalScopes(['unit'])->lockForUpdate()->findOrFail((int) $input['tagihan_id']);

        if (! in_array($tagihan->status, [StatusTagihan::Belum, StatusTagihan::Sebagian], true)) {
            throw ValidationException::withMessages(['tagihan_id' => 'Cicilan hanya untuk tagihan yang belum lunas.']);
        }

        $cicilan = collect((array) $input['cicilan'])->sortBy('jatuh_tempo')->values();
        $target = $tagihan->jumlah - $tagihan->diskon;

        if ((int) $cicilan->sum('jumlah') !== $target) {
            throw ValidationException::withMessages(['cicilan' => 'Total cicilan harus sama dengan tagihan setelah potongan ('.Rupiah::format($target).').']);
        }

        $before = TagihanCicilan::query()->where('tagihan_id', $tagihan->id)->orderBy('ke')->get(['ke', 'jumlah', 'jatuh_tempo'])
            ->map(fn (TagihanCicilan $c): array => ['ke' => $c->ke, 'jumlah' => $c->jumlah, 'jatuh_tempo' => $c->jatuh_tempo->toDateString()])->all();

        // Jadwal lama diganti (rencana, bukan transaksi keuangan); riwayatnya tersimpan di audit log.
        TagihanCicilan::query()->where('tagihan_id', $tagihan->id)->delete();

        $after = [];

        foreach ($cicilan as $i => $c) {
            TagihanCicilan::query()->create(['tagihan_id' => $tagihan->id, 'ke' => $i + 1, 'jumlah' => (int) $c['jumlah'], 'jatuh_tempo' => $c['jatuh_tempo']]);
            $after[] = ['ke' => $i + 1, 'jumlah' => (int) $c['jumlah'], 'jatuh_tempo' => $c['jatuh_tempo']];
        }

        $tagihan->forceFill(['jatuh_tempo' => $cicilan->last()['jatuh_tempo']])->save();

        return ActionResult::ok(
            data: ['tagihan_id' => $tagihan->id, 'cicilan' => count($after)],
            subject: $tagihan,
            before: ['cicilan' => $before],
            after: ['cicilan' => $after],
            message: count($after).' cicilan dijadwalkan untuk '.$tagihan->nomor.'.',
        );
    }
}
