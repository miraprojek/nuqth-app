<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Queries\Ujian\EstimasiHonor;
use Illuminate\Validation\ValidationException;

/**
 * Atur tarif estimasi honor & pos RAB lain event ujian (Tahap 12C-2, D-160). Hanya estimasi bruto dalam rupiah
 * integer: tidak membuat jurnal, kuitansi, atau hitungan pajak — pembayaran & PPh tetap di modul Keuangan. R1.
 *
 * Input: ujian_event_id, tarif {kunci EstimasiHonor::TARIF: rupiah}, rab_lain [{uraian, volume, satuan, harga}].
 */
final class AturHonor extends Action
{
    use AksesEvent;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Atur estimasi honor ujian';
    }

    public function permission(): string
    {
        return 'ujian_event.honor';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehEvent($actor, self::event($input['ujian_event_id'] ?? null));
    }

    public function rules(array $input): array
    {
        $aturan = [
            'ujian_event_id' => ['required', 'integer', self::eventAda()],
            'tarif' => ['required', 'array'],
            'rab_lain' => ['present', 'array', 'max:30'],
            'rab_lain.*.uraian' => ['required', 'string', 'max:120'],
            'rab_lain.*.volume' => ['required', 'integer', 'min:1', 'max:100000'],
            'rab_lain.*.satuan' => ['required', 'string', 'max:30'],
            'rab_lain.*.harga' => ['required', 'integer', 'min:0', 'max:100000000'],
        ];

        foreach (array_keys(EstimasiHonor::TARIF) as $k) {
            $aturan["tarif.{$k}"] = ['nullable', 'integer', 'min:0', 'max:10000000'];
        }

        return $aturan;
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $event = self::event($input['ujian_event_id']) ?? throw ValidationException::withMessages(['ujian_event_id' => 'Event tidak ditemukan.']);
        self::pastikanBelumSelesai($event);
        $lama = $event->atur('honor');
        $tarif = array_map(fn (mixed $v): int => (int) $v, array_intersect_key(array_filter($input['tarif'], fn (mixed $v): bool => $v !== null && $v !== ''), EstimasiHonor::TARIF));
        $rab = array_map(fn (array $r): array => ['uraian' => trim((string) $r['uraian']), 'volume' => (int) $r['volume'], 'satuan' => trim((string) $r['satuan']), 'harga' => (int) $r['harga']], array_values($input['rab_lain']));
        $baru = ['tarif' => $tarif, 'rab_lain' => $rab];
        $event->forceFill(['pengaturan' => array_replace($event->pengaturan ?? [], ['honor' => $baru])])->save();

        return ActionResult::ok(data: $baru, subject: $event, before: $lama, after: $baru, message: 'Tarif estimasi honor tersimpan.');
    }
}
