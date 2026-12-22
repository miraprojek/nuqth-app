<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\Santri;
use App\Models\UjianEventPeserta;
use App\Models\UjianTugas;
use App\Models\UjianTugasPetugas;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Tambah atau hapus satu petugas pada tugas ujian & tanggal tertentu (Tahap 12C-2, D-159): pegawai, santri senior
 * (bukan peserta event), atau nama orang luar. Satu orang sekali per tugas per hari. R1.
 *
 * Input: ujian_event_id, hapus_id? | ujian_tugas_id, tanggal, pegawai_id|santri_id|nama_lain.
 */
final class SimpanPetugas extends Action
{
    use AksesEvent;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan petugas ujian';
    }

    public function permission(): string
    {
        return 'ujian_event.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehEvent($actor, self::event($input['ujian_event_id'] ?? null));
    }

    public function rules(array $input): array
    {
        if (isset($input['hapus_id'])) {
            return ['ujian_event_id' => ['required', 'integer', self::eventAda()], 'hapus_id' => ['required', 'integer']];
        }

        return [
            'ujian_event_id' => ['required', 'integer', self::eventAda()],
            'ujian_tugas_id' => ['required', 'integer'],
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'pegawai_id' => ['nullable', 'integer', Rule::exists('pegawai', 'id')->whereNull('deleted_at'), 'required_without_all:santri_id,nama_lain', 'prohibits:santri_id,nama_lain'],
            'santri_id' => ['nullable', 'integer', Rule::exists('santri', 'id')->whereNull('deleted_at'), 'prohibits:nama_lain'],
            'nama_lain' => ['nullable', 'string', 'max:80'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $event = self::event($input['ujian_event_id']) ?? throw ValidationException::withMessages(['ujian_event_id' => 'Event tidak ditemukan.']);
        self::pastikanBelumSelesai($event);

        if (isset($input['hapus_id'])) {
            $p = UjianTugasPetugas::query()->whereHas('tugas', fn ($q) => $q->where('ujian_event_id', $event->id))->find($input['hapus_id'])
                ?? throw ValidationException::withMessages(['hapus_id' => 'Petugas tidak ditemukan.']);
            $lama = $p->only(['ujian_tugas_id', 'pegawai_id', 'santri_id', 'nama_lain']) + ['tanggal' => $p->tanggal->toDateString()];
            $p->delete();

            return ActionResult::ok(data: ['id' => $p->id], subject: $event, before: $lama, after: [], message: 'Petugas dihapus.');
        }

        $tugas = UjianTugas::query()->where('ujian_event_id', $event->id)->find($input['ujian_tugas_id'])
            ?? throw ValidationException::withMessages(['ujian_tugas_id' => 'Tugas tidak ditemukan.']);

        if (! array_key_exists($input['tanggal'], $tugas->kebutuhan)) {
            throw ValidationException::withMessages(['tanggal' => 'Tugas ini tidak dijadwalkan pada tanggal itu.']);
        }

        if (isset($input['santri_id'])) {
            $santri = Santri::query()->withoutGlobalScopes()->find($input['santri_id']);

            if ($santri === null || $santri->unit_id !== $event->unit_id || UjianEventPeserta::query()->where('ujian_event_id', $event->id)->where('santri_id', $santri->id)->exists()) {
                throw ValidationException::withMessages(['santri_id' => 'Santri peserta event atau di luar unit tidak bisa ditugaskan.']);
            }
        }

        $orang = array_filter(['pegawai_id' => $input['pegawai_id'] ?? null, 'santri_id' => $input['santri_id'] ?? null, 'nama_lain' => isset($input['nama_lain']) ? trim($input['nama_lain']) : null]);

        if (UjianTugasPetugas::query()->where('ujian_tugas_id', $tugas->id)->whereDate('tanggal', $input['tanggal'])->where($orang)->exists()) {
            throw ValidationException::withMessages(['pegawai_id' => 'Orang ini sudah tercatat pada tugas & hari yang sama.']);
        }

        $p = UjianTugasPetugas::query()->create(['ujian_tugas_id' => $tugas->id, 'tanggal' => $input['tanggal'], 'otomatis' => false, ...$orang]);

        return ActionResult::ok(data: ['id' => $p->id], subject: $event, before: [], after: ['tugas' => $tugas->nama, 'tanggal' => $input['tanggal'], ...$orang], message: 'Petugas ditambahkan.');
    }
}
