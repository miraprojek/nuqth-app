<?php

namespace App\Actions\Lisan;

use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Support\Lisan\TataLisan;
use Illuminate\Validation\ValidationException;

/**
 * Pengaturan ujian lisan event (Tahap 12C-2, D-157): hari ujian lisan (dalam rentang event), slot sesi 1–3, jeda
 * antargiliran, dan sebutan kelompok L/P. Dua sesi wajib berjeda ≥ 5 menit. R1.
 */
final class AturUjianLisan extends AksiLisan
{
    public function title(): string
    {
        return 'Atur ujian lisan';
    }

    public function rules(array $input): array
    {
        return [
            'ujian_event_id' => ['required', 'integer', self::eventAda()],
            'hari' => ['required', 'array', 'min:1', 'max:31'],
            'hari.*' => ['date_format:Y-m-d', 'distinct'],
            'slot' => ['required', 'array', 'min:1', 'max:3'],
            'slot.*.mulai' => ['required', 'date_format:H:i'],
            'slot.*.selesai' => ['required', 'date_format:H:i'],
            'jeda_menit' => ['required', 'integer', 'min:0', 'max:30'],
            'sebutan_l' => ['nullable', 'string', 'max:20'],
            'sebutan_p' => ['nullable', 'string', 'max:20'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $event = self::eventSusun($input['ujian_event_id']);
        $hari = array_map(strval(...), $input['hari']);
        sort($hari);

        foreach ($hari as $h) {
            if ($h < $event->tanggal_mulai->toDateString() || $h > $event->tanggal_selesai->toDateString()) {
                throw ValidationException::withMessages(['hari' => "Tanggal {$h} di luar rentang event."]);
            }
        }

        $slot = array_values(array_map(fn (array $s): array => ['mulai' => (string) $s['mulai'], 'selesai' => (string) $s['selesai']], $input['slot']));

        foreach ($slot as $i => $s) {
            if ($s['selesai'] <= $s['mulai']) {
                throw ValidationException::withMessages(["slot.{$i}.selesai" => 'Jam selesai sesi '.($i + 1).' harus setelah jam mulai.']);
            }

            if ($i > 0 && strtotime($s['mulai']) - strtotime($slot[$i - 1]['selesai']) < 300) {
                throw ValidationException::withMessages(["slot.{$i}.mulai" => 'Beri jeda minimal 5 menit setelah sesi '.$i.'.']);
            }
        }

        $baru = ['hari' => $hari, 'slot' => $slot, 'jeda_menit' => (int) $input['jeda_menit'],
            'sebutan' => array_filter(['L' => $input['sebutan_l'] ?? null, 'P' => $input['sebutan_p'] ?? null])];
        $lama = TataLisan::atur($event);
        $pengaturan = $event->pengaturan ?? [];
        $pengaturan['lisan'] = array_replace(is_array($pengaturan['lisan'] ?? null) ? $pengaturan['lisan'] : [], $baru);
        $event->update(['pengaturan' => $pengaturan]);

        return ActionResult::ok(data: ['id' => $event->id], subject: $event, before: ['lisan' => $lama], after: ['lisan' => $baru], message: 'Pengaturan ujian lisan tersimpan.');
    }
}
