<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\PolaKursi;
use App\Support\Ujian\TataTulis;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Atur bagian `tulis` pengaturan event (Tahap 12C-2): jam sesi, batas sesi harian, kebutuhan pengawas, mapel yang
 * dinonaktifkan di event ini, dan pola kursi. Bagian lain `pengaturan` tidak disentuh. R1.
 *
 * Input: ujian_event_id, slot[]: {mulai, selesai}, maks_sesi_hari, pengawas_per_ruang, cadangan_per_sesi, mapel_nonaktif[], pola_kursi.
 */
final class AturUjianTulis extends Action
{
    use AksesEvent;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Atur ujian tulis event';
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
            'slot' => ['required', 'array', 'min:1', 'max:6'],
            'slot.*.mulai' => ['required', 'date_format:H:i'],
            'slot.*.selesai' => ['required', 'date_format:H:i'],
            'maks_sesi_hari' => ['required', 'integer', 'min:1', 'max:6'],
            'pengawas_per_ruang' => ['required', 'integer', 'min:1', 'max:4'],
            'cadangan_per_sesi' => ['required', 'integer', 'min:0', 'max:10'],
            'mapel_nonaktif' => ['sometimes', 'array'],
            'mapel_nonaktif.*' => ['integer', 'exists:mapel,id'],
            'pola_kursi' => ['required', Rule::enum(PolaKursi::class)],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $event = self::event($input['ujian_event_id']) ?? throw ValidationException::withMessages(['ujian_event_id' => 'Event tidak ditemukan.']);
        self::pastikanBisaDisusun($event);

        $slot = array_values(array_map(fn (array $s): array => ['mulai' => (string) $s['mulai'], 'selesai' => (string) $s['selesai']], $input['slot']));

        foreach ($slot as $i => $s) {
            if ($s['selesai'] <= $s['mulai']) {
                throw ValidationException::withMessages(["slot.{$i}.selesai" => 'Jam selesai sesi '.($i + 1).' harus setelah jam mulai.']);
            }

            if ($i > 0 && $s['mulai'] < $slot[$i - 1]['selesai']) {
                throw ValidationException::withMessages(["slot.{$i}.mulai" => 'Sesi '.($i + 1).' harus dimulai setelah sesi '.$i.' selesai.']);
            }
        }

        $baru = [
            'slot' => $slot,
            'maks_sesi_hari' => min((int) $input['maks_sesi_hari'], count($slot)),
            'pengawas_per_ruang' => (int) $input['pengawas_per_ruang'],
            'cadangan_per_sesi' => (int) $input['cadangan_per_sesi'],
            'mapel_nonaktif' => array_values(array_unique(array_map(intval(...), $input['mapel_nonaktif'] ?? []))),
            'pola_kursi' => (string) $input['pola_kursi'],
        ];
        $lama = TataTulis::atur($event);
        $pengaturan = $event->pengaturan ?? [];
        $pengaturan['tulis'] = array_replace(is_array($pengaturan['tulis'] ?? null) ? $pengaturan['tulis'] : [], $baru);
        $event->update(['pengaturan' => $pengaturan]);

        $peringatan = $event->jadwalTulis()->where('sesi_ke', '>', count($slot))->exists()
            ? ['Ada jadwal pada sesi yang kini tidak ada. Pindahkan jadwal tersebut atau susun ulang.'] : [];

        return ActionResult::ok(data: ['id' => $event->id], subject: $event, before: ['tulis' => $lama], after: ['tulis' => $baru], warnings: $peringatan, message: 'Pengaturan ujian tulis tersimpan.');
    }
}
