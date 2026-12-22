<?php

namespace App\Actions\Lisan;

use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Models\UjianEventPeserta;
use App\Models\UjianLisanKelompok;
use App\Models\UjianLisanMajelis;
use App\Support\Lisan\TataLisan;
use Illuminate\Validation\ValidationException;

/**
 * Pindahkan satu peserta ke kelompok lisan lain yang sejenis kelamin (Tahap 12C-2, D-157); giliran di majelis kedua
 * kelompok disamakan. Ditolak bila peserta sudah dipanggil/dinilai. R1.
 *
 * Input: ujian_event_id, ujian_event_peserta_id, ujian_lisan_kelompok_id.
 */
final class PindahKelompok extends AksiLisan
{
    public function title(): string
    {
        return 'Pindah kelompok ujian lisan';
    }

    public function rules(array $input): array
    {
        return [
            'ujian_event_id' => ['required', 'integer', self::eventAda()],
            'ujian_event_peserta_id' => ['required', 'integer'],
            'ujian_lisan_kelompok_id' => ['required', 'integer'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $event = self::eventSusun($input['ujian_event_id']);
        $p = UjianEventPeserta::query()->where('ujian_event_id', $event->id)->with('santri:id,nama,jk')->find($input['ujian_event_peserta_id'])
            ?? throw ValidationException::withMessages(['ujian_event_peserta_id' => 'Peserta bukan peserta event ini.']);
        $tujuan = UjianLisanKelompok::query()->where('ujian_event_id', $event->id)->find($input['ujian_lisan_kelompok_id'])
            ?? throw ValidationException::withMessages(['ujian_lisan_kelompok_id' => 'Kelompok tidak ditemukan di event ini.']);

        if ($tujuan->jk !== $p->santri->jk) {
            throw ValidationException::withMessages(['ujian_lisan_kelompok_id' => 'Kelompok tujuan berbeda putra/putri.']);
        }

        $asal = $p->lisan_kelompok_id;

        if ($asal === $tujuan->id) {
            throw ValidationException::withMessages(['ujian_lisan_kelompok_id' => 'Peserta sudah di kelompok ini.']);
        }

        $p->update(['lisan_kelompok_id' => $tujuan->id, 'lisan_urutan' => (int) UjianEventPeserta::query()->where('lisan_kelompok_id', $tujuan->id)->max('lisan_urutan') + 1]);
        UjianLisanMajelis::query()->whereIn('ujian_lisan_kelompok_id', array_filter([$asal, $tujuan->id]))->get()->each(TataLisan::sinkronGiliran(...));

        return ActionResult::ok(data: ['dari' => $asal, 'ke' => $tujuan->id], subject: $p, before: ['lisan_kelompok_id' => $asal], after: ['lisan_kelompok_id' => $tujuan->id],
            message: "{$p->santri->nama} dipindah ke {$tujuan->nama}.");
    }
}
