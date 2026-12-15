<?php

namespace App\Actions\Sarpras;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\PemeliharaanJadwal;
use App\Models\PemeliharaanLog;
use Illuminate\Support\Carbon;

/** Catat pelaksanaan pemeliharaan; jadwal berikutnya maju sebesar interval dari tanggal pelaksanaan. R1. */
final class CatatPemeliharaan extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Catat pemeliharaan';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if ($actor->can('sarpras.kelola')) {
            return true;
        }

        $pj = PemeliharaanJadwal::query()->whereKey(self::id($input, 'pemeliharaan_jadwal_id'))->value('pj_user_id');

        return $actor->userId !== null && $pj !== null && (int) $pj === $actor->userId;
    }

    public function rules(array $input): array
    {
        return [
            'pemeliharaan_jadwal_id' => ['required', 'integer', 'exists:pemeliharaan_jadwal,id'],
            'tanggal' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'hasil' => ['required', 'string', 'max:500'],
            'biaya' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $j = PemeliharaanJadwal::query()->lockForUpdate()->findOrFail((int) $input['pemeliharaan_jadwal_id']);
        $tanggal = Carbon::parse($input['tanggal'] ?? today()->toDateString());
        $log = PemeliharaanLog::query()->create(['pemeliharaan_jadwal_id' => $j->id, 'tanggal' => $tanggal->toDateString(), 'hasil' => $input['hasil'], 'biaya' => $input['biaya'] ?? null]);
        $sebelum = $j->berikutnya->toDateString();
        $j->forceFill(['berikutnya' => $tanggal->copy()->addDays($j->interval_hari)->toDateString()])->save();

        return ActionResult::ok(data: ['id' => $log->id], subject: $j, before: ['berikutnya' => $sebelum], after: ['berikutnya' => $j->berikutnya->toDateString()],
            message: 'Pemeliharaan dicatat; jadwal berikutnya '.$j->berikutnya->translatedFormat('j F Y').'.');
    }
}
