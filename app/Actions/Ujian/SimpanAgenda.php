<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\UjianAgenda;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Simpan seluruh timeline persiapan event sekaligus (Tahap 12C-2): baris lama diganti daftar baru. R1.
 *
 * Input: ujian_event_id, agenda[]: {judul, mulai, selesai, pic_pegawai_id?, progres?}.
 */
final class SimpanAgenda extends Action
{
    use AksesEvent;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan timeline event ujian';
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
        return [
            'ujian_event_id' => ['required', 'integer', self::eventAda()],
            'agenda' => ['present', 'array', 'max:60'],
            'agenda.*.judul' => ['required', 'string', 'max:150'],
            'agenda.*.mulai' => ['required', 'date'],
            'agenda.*.selesai' => ['required', 'date'],
            'agenda.*.pic_pegawai_id' => ['nullable', 'integer', Rule::exists('pegawai', 'id')->whereNull('deleted_at')],
            'agenda.*.progres' => ['nullable', 'integer', 'min:0', 'max:100'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $event = self::event($input['ujian_event_id']) ?? throw ValidationException::withMessages(['ujian_event_id' => 'Event tidak ditemukan.']);
        self::pastikanBelumSelesai($event);

        foreach ($input['agenda'] as $i => $a) {
            if ($a['selesai'] < $a['mulai']) {
                throw ValidationException::withMessages(["agenda.{$i}.selesai" => "Agenda \"{$a['judul']}\" selesai sebelum mulai."]);
            }
        }

        $lama = UjianAgenda::query()->where('ujian_event_id', $event->id)->orderBy('urutan')->get(['judul', 'mulai', 'selesai', 'pic_pegawai_id', 'progres'])
            ->map(fn (UjianAgenda $a): array => [...$a->only(['judul', 'pic_pegawai_id', 'progres']), 'mulai' => $a->mulai->toDateString(), 'selesai' => $a->selesai->toDateString()])->all();
        UjianAgenda::query()->where('ujian_event_id', $event->id)->delete();

        $baru = [];

        foreach (array_values($input['agenda']) as $i => $a) {
            $baris = ['judul' => $a['judul'], 'mulai' => substr((string) $a['mulai'], 0, 10), 'selesai' => substr((string) $a['selesai'], 0, 10),
                'pic_pegawai_id' => isset($a['pic_pegawai_id']) ? (int) $a['pic_pegawai_id'] : null, 'progres' => (int) ($a['progres'] ?? 0)];
            UjianAgenda::query()->create(['ujian_event_id' => $event->id, 'urutan' => $i, ...$baris]);
            $baru[] = $baris;
        }

        return ActionResult::ok(data: ['jumlah' => count($baru)], subject: $event, before: ['agenda' => $lama], after: ['agenda' => $baru], message: count($baru).' butir timeline tersimpan.');
    }
}
