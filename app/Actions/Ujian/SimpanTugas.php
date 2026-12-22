<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\UjianTugas;
use App\Models\UjianTugasPetugas;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Simpan atau hapus satu jenis tugas ujian (Tahap 12C-2, D-159): nama, kebutuhan orang per tanggal event, L/P, dan
 * boleh dirangkap dengan tugas mengawas/menguji. Menghapus tugas ikut menghapus petugasnya. R1.
 *
 * Input: ujian_event_id, id?, hapus?, nama, keterangan?, kebutuhan {Y-m-d: jumlah}, jk?, boleh_rangkap?
 */
final class SimpanTugas extends Action
{
    use AksesEvent;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan tugas ujian';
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
        $hapus = ! empty($input['hapus']);

        return [
            'ujian_event_id' => ['required', 'integer', self::eventAda()],
            'id' => [$hapus ? 'required' : 'nullable', 'integer'],
            'hapus' => ['sometimes', 'boolean'],
            'nama' => [$hapus ? 'nullable' : 'required', 'string', 'max:80'],
            'keterangan' => ['nullable', 'string', 'max:300'],
            'kebutuhan' => [$hapus ? 'nullable' : 'required', 'array', 'max:31'],
            'kebutuhan.*' => ['integer', 'min:0', 'max:50'],
            'jk' => ['nullable', Rule::in(['L', 'P'])],
            'boleh_rangkap' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $event = self::event($input['ujian_event_id']) ?? throw ValidationException::withMessages(['ujian_event_id' => 'Event tidak ditemukan.']);
        self::pastikanBelumSelesai($event);
        $tugas = isset($input['id']) ? UjianTugas::query()->where('ujian_event_id', $event->id)->find($input['id']) : null;

        if (isset($input['id']) && $tugas === null) {
            throw ValidationException::withMessages(['id' => 'Tugas tidak ditemukan.']);
        }

        if (! empty($input['hapus'])) {
            /** @var UjianTugas $tugas */
            $lama = $tugas->only(['nama', 'kebutuhan']);
            UjianTugasPetugas::query()->where('ujian_tugas_id', $tugas->id)->delete();
            $tugas->delete();

            return ActionResult::ok(data: ['id' => $tugas->id], subject: $event, before: $lama, after: [], message: "Tugas {$lama['nama']} dihapus.");
        }

        $kebutuhan = [];

        foreach ($input['kebutuhan'] as $tanggal => $n) {
            $t = Carbon::hasFormat((string) $tanggal, 'Y-m-d') ? Carbon::parse((string) $tanggal) : null;

            if ($t === null || $t->lt($event->tanggal_mulai->copy()->startOfDay()) || $t->gt($event->tanggal_selesai->copy()->endOfDay())) {
                throw ValidationException::withMessages(['kebutuhan' => "Tanggal {$tanggal} di luar rentang event."]);
            }

            if ((int) $n > 0) {
                $kebutuhan[$t->toDateString()] = (int) $n;
            }
        }

        ksort($kebutuhan);

        if (UjianTugas::query()->where('ujian_event_id', $event->id)->where('nama', trim((string) $input['nama']))->when($tugas, fn ($q) => $q->whereKeyNot($tugas->id))->exists()) {
            throw ValidationException::withMessages(['nama' => 'Nama tugas sudah dipakai di event ini.']);
        }

        $lama = $tugas?->only(['nama', 'kebutuhan', 'jk', 'boleh_rangkap']) ?? [];
        $tugas ??= new UjianTugas(['ujian_event_id' => $event->id, 'urutan' => (int) UjianTugas::query()->where('ujian_event_id', $event->id)->max('urutan') + 1]);
        $tugas->fill(['nama' => trim((string) $input['nama']), 'keterangan' => $input['keterangan'] ?? null, 'kebutuhan' => $kebutuhan,
            'jk' => $input['jk'] ?? null, 'boleh_rangkap' => (bool) ($input['boleh_rangkap'] ?? false)])->save();

        return ActionResult::ok(data: ['id' => $tugas->id], subject: $event, before: $lama,
            after: ['nama' => $tugas->nama, 'kebutuhan' => $kebutuhan, 'jk' => $tugas->jk?->value, 'boleh_rangkap' => $tugas->boleh_rangkap], message: "Tugas {$tugas->nama} tersimpan.");
    }
}
