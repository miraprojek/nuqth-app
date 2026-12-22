<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\UjianTulisHasil;
use App\Models\UjianTulisJadwal;
use App\Support\Ujian\AksesKoreksi;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Kunci atau buka kunci nilai ujian tulis satu jadwal (Tahap 12C-2, D-156). Mengunci butuh semua peserta yang hadir
 * (termasuk susulan selesai) bernilai; membuka hanya oleh panitia dengan alasan, dan ditolak bila nilai sudah
 * dikirim ke lembar nilai rombel. R2.
 *
 * Input: ujian_tulis_jadwal_id, buka? (bool), alasan? (wajib saat buka).
 */
final class KunciNilaiTulis extends Action
{
    use AksesEvent;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Kunci nilai ujian tulis';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $jadwal = UjianTulisJadwal::query()->find((int) ($input['ujian_tulis_jadwal_id'] ?? 0));

        if ($jadwal === null) {
            return $actor->isSystem() || $actor->can('ujian_event.view');
        }

        $boleh = ! empty($input['buka']) ? $actor->isSystem() || $actor->can('ujian_event.kelola') : AksesKoreksi::boleh($actor, $jadwal);

        return $boleh && $this->bolehEvent($actor, self::event($jadwal->ujian_event_id));
    }

    public function rules(array $input): array
    {
        return [
            'ujian_tulis_jadwal_id' => ['required', 'integer', 'exists:ujian_tulis_jadwal,id'],
            'buka' => ['sometimes', 'boolean'],
            'alasan' => [! empty($input['buka']) ? 'required' : 'nullable', 'string', 'max:300'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        /** @var UjianTulisJadwal $jadwal */
        $jadwal = UjianTulisJadwal::query()->with('mapel')->lockForUpdate()->findOrFail($input['ujian_tulis_jadwal_id']);
        $nama = "{$jadwal->mapel->nama} tingkat {$jadwal->tingkat}";

        if (! empty($input['buka'])) {
            if ($jadwal->nilai_dikunci_pada === null) {
                throw ValidationException::withMessages(['ujian_tulis_jadwal_id' => 'Nilai belum dikunci.']);
            }

            if (UjianTulisHasil::query()->where('ujian_tulis_jadwal_id', $jadwal->id)->whereNotNull('dikirim_ke_nilai_pada')->exists()) {
                throw ValidationException::withMessages(['ujian_tulis_jadwal_id' => 'Nilai sudah dikirim ke lembar nilai rombel; batalkan dari sana lebih dulu.']);
            }

            $lama = $jadwal->nilai_dikunci_pada->toDateTimeString();
            $jadwal->forceFill(['nilai_dikunci_pada' => null, 'nilai_dikunci_oleh' => null])->save();

            return ActionResult::ok(data: ['dikunci' => false], subject: $jadwal, before: ['nilai_dikunci_pada' => $lama],
                after: ['nilai_dikunci_pada' => null, 'alasan' => $input['alasan']], message: "Kunci nilai {$nama} dibuka.");
        }

        if ($jadwal->nilai_dikunci_pada !== null) {
            throw ValidationException::withMessages(['ujian_tulis_jadwal_id' => 'Nilai sudah dikunci.']);
        }

        $kosong = UjianTulisHasil::query()->where('ujian_tulis_jadwal_id', $jadwal->id)->whereNull('nilai')
            ->where(fn ($q) => $q->whereIn('kehadiran', ['hadir', 'terlambat'])->orWhere('susulan_status', 'selesai'))->count();

        if ($kosong > 0) {
            throw ValidationException::withMessages(['ujian_tulis_jadwal_id' => "{$kosong} peserta hadir belum bernilai."]);
        }

        if (! UjianTulisHasil::query()->where('ujian_tulis_jadwal_id', $jadwal->id)->whereNotNull('nilai')->exists()) {
            throw ValidationException::withMessages(['ujian_tulis_jadwal_id' => 'Belum ada nilai yang bisa dikunci.']);
        }

        $jadwal->forceFill(['nilai_dikunci_pada' => Carbon::now(), 'nilai_dikunci_oleh' => $actor->userId])->save();

        return ActionResult::ok(data: ['dikunci' => true], subject: $jadwal, before: ['nilai_dikunci_pada' => null],
            after: ['nilai_dikunci_pada' => $jadwal->nilai_dikunci_pada->toDateTimeString()], message: "Nilai {$nama} dikunci.");
    }
}
