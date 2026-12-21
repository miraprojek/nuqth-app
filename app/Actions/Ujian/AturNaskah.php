<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\UjianNaskah;
use App\Models\UjianTulisJadwal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Tetapkan penyusun, penelaah, dan tenggat naskah satu jadwal ujian tulis (Tahap 12C-2, D-153). Penyusun bawaan =
 * pengampu mapel di rombel jadwal. R1.
 *
 * Input: ujian_tulis_jadwal_id, pembuat_id?, penelaah_id?, tenggat?.
 */
final class AturNaskah extends Action
{
    use AksesEvent;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Atur naskah soal';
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
        return [
            'ujian_tulis_jadwal_id' => ['required', 'integer', 'exists:ujian_tulis_jadwal,id'],
            'pembuat_id' => ['nullable', 'integer', 'exists:pegawai,id'],
            'penelaah_id' => ['nullable', 'integer', 'exists:pegawai,id', 'different:pembuat_id'],
            'tenggat' => ['nullable', 'date'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $jadwal = UjianTulisJadwal::query()->with('mapel')->findOrFail($input['ujian_tulis_jadwal_id']);
        $event = self::event($jadwal->ujian_event_id) ?? throw ValidationException::withMessages(['ujian_tulis_jadwal_id' => 'Event tidak ditemukan.']);
        self::pastikanBelumSelesai($event, 'ujian_tulis_jadwal_id');

        $naskah = UjianNaskah::query()->firstOrNew(['ujian_tulis_jadwal_id' => $jadwal->id]);
        $sebelum = $naskah->exists ? $naskah->only(['pembuat_id', 'penelaah_id']) + ['tenggat' => $naskah->tenggat?->toDateString()] : [];
        $pembuat = $input['pembuat_id'] ?? $naskah->pembuat_id ?? DB::table('ujian_tulis_jadwal_kelas as jk')->join('mapel_kelas as mk', 'mk.id', '=', 'jk.mapel_kelas_id')
            ->where('jk.ujian_tulis_jadwal_id', $jadwal->id)->whereNotNull('mk.pegawai_id')->orderBy('jk.kelas_id')->value('mk.pegawai_id');

        if ($pembuat !== null && (int) $pembuat === (int) ($input['penelaah_id'] ?? 0)) {
            throw ValidationException::withMessages(['penelaah_id' => 'Penelaah harus orang lain selain penyusun.']);
        }

        if (isset($input['tenggat']) && $input['tenggat'] > $jadwal->tanggal->toDateString()) {
            throw ValidationException::withMessages(['tenggat' => 'Tenggat naskah harus sebelum hari ujiannya.']);
        }

        $naskah->fill(['pembuat_id' => $pembuat, 'penelaah_id' => $input['penelaah_id'] ?? $naskah->penelaah_id, 'tenggat' => $input['tenggat'] ?? $naskah->tenggat,
            'status' => $naskah->status ?? 'belum'])->save();

        return ActionResult::ok(data: ['id' => $naskah->id], subject: $naskah, before: $sebelum,
            after: $naskah->only(['pembuat_id', 'penelaah_id']) + ['tenggat' => $naskah->tenggat?->toDateString()], message: "Naskah {$jadwal->mapel->nama} diatur.");
    }
}
