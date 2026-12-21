<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\UjianTulisJadwal;
use Illuminate\Validation\ValidationException;

/**
 * Hapus (lunak) jadwal ujian tulis yang belum berjalan (Tahap 12C-2). Jadwal yang sudah punya presensi, nilai, atau
 * berkas naskah ditolak. R1.
 *
 * Input: ujian_tulis_jadwal_id.
 */
final class HapusJadwalTulis extends Action
{
    use AksesEvent;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Hapus jadwal ujian tulis';
    }

    public function permission(): string
    {
        return 'ujian_event.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $jadwal = UjianTulisJadwal::query()->find($input['ujian_tulis_jadwal_id'] ?? 0);

        return parent::authorize($actor, $input) && $this->bolehEvent($actor, $jadwal === null ? null : self::event($jadwal->ujian_event_id));
    }

    public function rules(array $input): array
    {
        return ['ujian_tulis_jadwal_id' => ['required', 'integer', 'exists:ujian_tulis_jadwal,id']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $jadwal = UjianTulisJadwal::query()->with(['mapel', 'naskah'])->findOrFail($input['ujian_tulis_jadwal_id']);
        $event = self::event($jadwal->ujian_event_id) ?? throw ValidationException::withMessages(['ujian_tulis_jadwal_id' => 'Event tidak ditemukan.']);
        self::pastikanBisaDisusun($event, 'ujian_tulis_jadwal_id');

        if ($jadwal->hasil()->where(fn ($q) => $q->whereNotNull('kehadiran')->orWhereNotNull('nilai'))->exists()) {
            throw ValidationException::withMessages(['ujian_tulis_jadwal_id' => 'Jadwal sudah punya presensi atau nilai, jadi tidak dapat dihapus.']);
        }

        if ($jadwal->naskah !== null && ($jadwal->naskah->berkas ?? []) !== []) {
            throw ValidationException::withMessages(['ujian_tulis_jadwal_id' => 'Naskah soal sudah diunggah. Pindahkan jadwalnya saja agar naskah tetap tersimpan.']);
        }

        $sebelum = $jadwal->only(['mapel_id', 'tingkat', 'sesi_ke']) + ['tanggal' => $jadwal->tanggal->toDateString()];
        $jadwal->naskah?->delete();
        $jadwal->delete();

        return ActionResult::ok(data: ['id' => $jadwal->id], subject: $jadwal, before: $sebelum, after: [], message: "Jadwal {$jadwal->mapel->nama} tingkat {$jadwal->tingkat} dihapus.");
    }
}
