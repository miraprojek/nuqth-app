<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\KehadiranUjian;
use App\Models\UjianRuangSesi;
use App\Models\UjianTulisHasil;
use App\Queries\Ujian\RosterRuang;
use App\Support\Ujian\AksesNaskah;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Finalkan berita acara ruang-sesi (Tahap 12C-2, D-155): butuh tanda tangan; peserta yang belum berstatus dicatat
 * alpa (bila diminta) atau finalisasi ditolak. Setelah final, presensi dan berita acara ruang itu terkunci. R2.
 *
 * Input: ujian_ruang_sesi_id, tandai_alpa? (bawaan true).
 */
final class FinalkanBeritaAcara extends Action
{
    use AksesEvent;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Finalkan berita acara ujian';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $rs = UjianRuangSesi::query()->find((int) ($input['ujian_ruang_sesi_id'] ?? 0));

        return $rs === null ? $actor->isSystem() || $actor->can('ujian_event.view')
            : AksesNaskah::bolehAwasi($actor, $rs->id) && $this->bolehEvent($actor, self::event($rs->ujian_event_id));
    }

    public function rules(array $input): array
    {
        return [
            'ujian_ruang_sesi_id' => ['required', 'integer', 'exists:ujian_ruang_sesi,id'],
            'tandai_alpa' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        /** @var UjianRuangSesi $rs */
        $rs = UjianRuangSesi::query()->lockForUpdate()->findOrFail($input['ujian_ruang_sesi_id']);

        if ($rs->ba_final_pada !== null) {
            throw ValidationException::withMessages(['ujian_ruang_sesi_id' => 'Berita acara sudah final.']);
        }

        if ($rs->ttd_path === null) {
            throw ValidationException::withMessages(['ttd' => 'Bubuhkan tanda tangan pengawas sebelum finalisasi.']);
        }

        $belum = array_values(array_filter(RosterRuang::peserta($rs), fn (array $p): bool => $p['kehadiran'] === null));

        if ($belum !== [] && ! ($input['tandai_alpa'] ?? true)) {
            throw ValidationException::withMessages(['ujian_ruang_sesi_id' => count($belum).' peserta belum berstatus kehadiran.']);
        }

        foreach ($belum as $p) {
            UjianTulisHasil::query()->updateOrCreate(
                ['ujian_tulis_jadwal_id' => $p['jadwal_id'], 'ujian_event_peserta_id' => $p['id']],
                ['kehadiran' => KehadiranUjian::Alpa, 'cara_hadir' => 'manual'],
            );
        }

        $rekap = RosterRuang::rekap($rs);
        $rs->forceFill(['ba_final_pada' => Carbon::now(), 'ba_final_oleh' => $actor->userId, 'berita_acara' => [...($rs->berita_acara ?? []), 'rekap' => $rekap]])->save();

        return ActionResult::ok(
            data: ['id' => $rs->id, 'alpa_otomatis' => count($belum), 'rekap' => $rekap],
            subject: $rs,
            before: ['ba_final_pada' => null],
            after: ['ba_final_pada' => $rs->ba_final_pada->toDateTimeString(), 'alpa_otomatis' => count($belum), 'rekap' => $rekap],
            message: 'Berita acara final.'.($belum !== [] ? ' '.count($belum).' peserta dicatat alpa.' : ''),
        );
    }
}
