<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\UjianRuangSesi;
use App\Models\UjianSesiPengawas;
use App\Support\Ujian\AksesNaskah;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Check-in pengawas di ruang yang ditugaskan (Tahap 12C-2, D-155): pengawas itu sendiri dalam jendela sesi
 * (1 jam sebelum mulai s.d. selesai), atau panitia kapan saja. Diulang = tetap jam pertama. R1.
 *
 * Input: ujian_sesi_pengawas_id.
 */
final class CatatHadirPengawas extends Action
{
    use AksesEvent;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Catat kehadiran pengawas';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $tugas = UjianSesiPengawas::query()->find((int) ($input['ujian_sesi_pengawas_id'] ?? 0));

        if ($tugas === null) {
            return $actor->isSystem() || $actor->can('ujian_event.view');
        }

        return ($actor->isSystem() || $actor->can('ujian_event.kelola') || $tugas->pegawai_id === AksesNaskah::pegawaiId($actor))
            && $this->bolehEvent($actor, self::event($tugas->ujian_event_id));
    }

    public function rules(array $input): array
    {
        return ['ujian_sesi_pengawas_id' => ['required', 'integer', 'exists:ujian_sesi_pengawas,id']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        /** @var UjianSesiPengawas $tugas */
        $tugas = UjianSesiPengawas::query()->with('pegawai.user')->lockForUpdate()->findOrFail($input['ujian_sesi_pengawas_id']);

        if ($tugas->status !== 'bertugas') {
            throw ValidationException::withMessages(['ujian_sesi_pengawas_id' => 'Penugasan ini sudah digantikan.']);
        }

        if ($tugas->hadir_pada !== null) {
            return ActionResult::ok(data: ['id' => $tugas->id, 'ulang' => true], subject: $tugas, before: [], after: [], message: 'Kehadiran sudah tercatat pukul '.$tugas->hadir_pada->format('H.i').'.');
        }

        $rs = $tugas->ujian_ruang_sesi_id ? UjianRuangSesi::query()->find($tugas->ujian_ruang_sesi_id)
            : UjianRuangSesi::query()->where('ujian_event_id', $tugas->ujian_event_id)->whereDate('tanggal', $tugas->tanggal)->where('sesi_ke', $tugas->sesi_ke)->orderBy('mulai')->first();
        $kini = Carbon::now();

        if (! ($actor->isSystem() || $actor->can('ujian_event.kelola')) && $rs !== null
            && ($kini->lt($rs->mulai->copy()->subHour()) || $kini->gt($rs->selesai))) {
            throw ValidationException::withMessages(['ujian_sesi_pengawas_id' => 'Check-in dibuka 1 jam sebelum sesi mulai sampai sesi selesai.']);
        }

        $tugas->forceFill(['hadir_pada' => $kini])->save();

        return ActionResult::ok(
            data: ['id' => $tugas->id, 'ulang' => false],
            subject: $tugas,
            before: ['hadir_pada' => null],
            after: ['hadir_pada' => $kini->toDateTimeString()],
            message: $tugas->pegawai->nama().' hadir pukul '.$kini->format('H.i').'.',
        );
    }
}
