<?php

namespace App\Actions\Lisan;

use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\UjianLisanGiliran;
use App\Models\UjianLisanMajelis;
use Illuminate\Validation\ValidationException;

/**
 * Buka kembali majelis lisan yang sudah final (Tahap 12C-2, D-158): hanya panitia, wajib beralasan, dan ditolak bila
 * nilainya sudah dikirim ke lembar nilai rombel. R2.
 *
 * Input: ujian_lisan_majelis_id, alasan.
 */
final class BukaMajelis extends AksiMajelis
{
    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Buka majelis ujian lisan';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $m = self::majelis($input);

        return $actor->isSystem() || ($actor->can('ujian_lisan.kelola') && ($m === null || $this->bolehEvent($actor, self::event($m->ujian_event_id))));
    }

    public function rules(array $input): array
    {
        return ['ujian_lisan_majelis_id' => ['required', 'integer', 'exists:ujian_lisan_majelis,id'], 'alasan' => ['required', 'string', 'min:5', 'max:300']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $m = UjianLisanMajelis::query()->with('event')->lockForUpdate()->findOrFail($input['ujian_lisan_majelis_id']);
        self::pastikanBelumSelesai($m->event, 'ujian_lisan_majelis_id');

        if ($m->final_pada === null) {
            throw ValidationException::withMessages(['ujian_lisan_majelis_id' => 'Majelis belum final.']);
        }

        if (UjianLisanGiliran::query()->where('ujian_lisan_majelis_id', $m->id)->whereNotNull('dikirim_ke_nilai_pada')->exists()) {
            throw ValidationException::withMessages(['ujian_lisan_majelis_id' => 'Nilai majelis ini sudah dikirim ke lembar nilai rombel.']);
        }

        $lama = $m->final_pada->toDateTimeString();
        $m->forceFill(['final_pada' => null, 'final_oleh' => null])->save();

        return ActionResult::ok(data: ['id' => $m->id], subject: $m, before: ['final_pada' => $lama], after: ['final_pada' => null, 'alasan' => $input['alasan']], message: 'Majelis dibuka kembali.');
    }
}
