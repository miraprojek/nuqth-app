<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Actions\Akademik\Ujian\TerbitkanUjian;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\UjianEventPeserta;
use App\Support\Ujian\QrPeserta;

/**
 * Ganti QR dan kode akses satu peserta (kartu hilang/tersebar) sehingga kartu lama tidak berlaku lagi (D-145). R2.
 *
 * Input: peserta_id.
 */
final class PerbaruiQrPeserta extends Action
{
    use AksesEvent;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Perbarui QR kartu peserta';
    }

    public function permission(): string
    {
        return 'ujian_event.kartu';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input)
            && $this->bolehEvent($actor, self::event(UjianEventPeserta::query()->whereKey(self::id($input, 'peserta_id'))->value('ujian_event_id')));
    }

    public function rules(array $input): array
    {
        return ['peserta_id' => ['required', 'integer', 'exists:ujian_event_peserta,id']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $p = UjianEventPeserta::query()->with('event')->findOrFail($input['peserta_id']);
        self::pastikanBelumSelesai($p->event, 'peserta_id');
        $p->update(['qr_acak' => QrPeserta::acakBaru(), 'kode_akses' => TerbitkanUjian::acak(6)]);

        return ActionResult::ok(data: ['id' => $p->id], subject: $p, before: [], after: ['kartu' => 'QR dan kode akses diganti'], message: "Kartu {$p->no_peserta} diperbarui. Cetak ulang kartunya; kartu lama tidak berlaku.");
    }
}
