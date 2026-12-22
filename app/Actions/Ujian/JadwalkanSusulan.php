<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Pegawai;
use App\Models\UjianTulisHasil;
use App\Queries\Ujian\PetugasUjian;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Ujian susulan untuk peserta yang izin/sakit (atau alpa dengan keputusan panitia) pada satu jadwal tulis
 * (Tahap 12C-2, D-155): waktu, ruang, dan pengawas; pengawas dicek bentroknya. Status selesai mencatat ia hadir. R1.
 *
 * Input: ujian_tulis_hasil_id, status (dijadwalkan|selesai|batal), mulai?, selesai?, ruang_id?, pegawai_id?.
 */
final class JadwalkanSusulan extends Action
{
    use AksesEvent;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Jadwalkan ujian susulan';
    }

    public function permission(): string
    {
        return 'ujian_event.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $hasil = UjianTulisHasil::query()->with('jadwal')->find((int) ($input['ujian_tulis_hasil_id'] ?? 0));

        return parent::authorize($actor, $input) && ($hasil === null || $this->bolehEvent($actor, self::event($hasil->jadwal->ujian_event_id)));
    }

    public function rules(array $input): array
    {
        $jadwal = ($input['status'] ?? null) === 'dijadwalkan';

        return [
            'ujian_tulis_hasil_id' => ['required', 'integer', 'exists:ujian_tulis_hasil,id'],
            'status' => ['required', Rule::in(['dijadwalkan', 'selesai', 'batal'])],
            'mulai' => [Rule::requiredIf($jadwal), 'nullable', 'date'],
            'selesai' => [Rule::requiredIf($jadwal), 'nullable', 'date', 'after:mulai'],
            'ruang_id' => [Rule::requiredIf($jadwal), 'nullable', 'integer', 'exists:ruang,id'],
            'pegawai_id' => ['nullable', 'integer', 'exists:pegawai,id'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        /** @var UjianTulisHasil $hasil */
        $hasil = UjianTulisHasil::query()->with(['jadwal.mapel', 'peserta.santri'])->lockForUpdate()->findOrFail($input['ujian_tulis_hasil_id']);
        $sebelum = $hasil->only(['susulan_status', 'susulan_mulai', 'susulan_selesai', 'susulan_ruang_id', 'susulan_pegawai_id', 'kehadiran']);

        if ($hasil->kehadiran === null || $hasil->kehadiran->ikutUjian()) {
            throw ValidationException::withMessages(['ujian_tulis_hasil_id' => 'Susulan hanya untuk peserta yang izin, sakit, atau alpa.']);
        }

        if ($input['status'] === 'dijadwalkan') {
            $mulai = Carbon::parse($input['mulai']);
            $selesai = Carbon::parse($input['selesai']);

            if (! empty($input['pegawai_id']) && ($bentrok = PetugasUjian::bentrokPegawai((int) $input['pegawai_id'], $mulai, $selesai, 0)) !== null) {
                throw ValidationException::withMessages(['pegawai_id' => (Pegawai::query()->find($input['pegawai_id'])?->nama() ?? 'Pengawas').' bentrok: '.$bentrok]);
            }

            $hasil->fill(['susulan_status' => 'dijadwalkan', 'susulan_mulai' => $mulai, 'susulan_selesai' => $selesai, 'susulan_ruang_id' => $input['ruang_id'], 'susulan_pegawai_id' => $input['pegawai_id'] ?? null]);
        } elseif ($input['status'] === 'selesai') {
            if ($hasil->susulan_status !== 'dijadwalkan') {
                throw ValidationException::withMessages(['status' => 'Jadwalkan susulan lebih dulu.']);
            }

            // Kehadiran asal (izin/sakit) tetap terbaca dari riwayat audit; nilainya kini dari ujian susulan.
            $hasil->fill(['susulan_status' => 'selesai', 'kehadiran' => 'hadir', 'hadir_pada' => $hasil->susulan_mulai, 'cara_hadir' => 'manual']);
        } else {
            $hasil->fill(['susulan_status' => 'batal']);
        }

        $hasil->save();

        return ActionResult::ok(
            data: ['id' => $hasil->id, 'status' => $hasil->susulan_status],
            subject: $hasil,
            before: $sebelum,
            after: $hasil->only(['susulan_status', 'susulan_mulai', 'susulan_selesai', 'susulan_ruang_id', 'susulan_pegawai_id', 'kehadiran']),
            message: 'Susulan '.$hasil->peserta->santri->nama.' — '.$hasil->jadwal->mapel->nama.': '.$hasil->susulan_status.'.',
        );
    }
}
