<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\UjianEventPeserta;
use App\Models\UjianRuangEvent;
use Illuminate\Validation\ValidationException;

/**
 * Pindahkan peserta ke kursi lain, atau tukar dengan penghuninya (Tahap 12C-2, D-151). Ruang khusus L/P tidak boleh
 * menerima peserta berjenis kelamin lain. R1.
 *
 * Input: ujian_event_id, peserta_id, ruang_id, kursi.
 */
final class TukarKursi extends Action
{
    use AksesEvent;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Tukar kursi peserta';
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
            'peserta_id' => ['required', 'integer'],
            'ruang_id' => ['required', 'integer'],
            'kursi' => ['required', 'integer', 'min:1'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $event = self::event($input['ujian_event_id']) ?? throw ValidationException::withMessages(['ujian_event_id' => 'Event tidak ditemukan.']);
        self::pastikanBisaDisusun($event);

        $p = UjianEventPeserta::query()->where('ujian_event_id', $event->id)->with('santri')->find($input['peserta_id'])
            ?? throw ValidationException::withMessages(['peserta_id' => 'Peserta bukan bagian event ini.']);
        $ruang = UjianRuangEvent::query()->where('ujian_event_id', $event->id)->where('ruang_id', $input['ruang_id'])->first()
            ?? throw ValidationException::withMessages(['ruang_id' => 'Ruang bukan bagian event ini.']);

        if ((int) $input['kursi'] > $ruang->kapasitas()) {
            throw ValidationException::withMessages(['kursi' => "Ruang ini hanya punya {$ruang->kapasitas()} kursi."]);
        }

        $lawan = UjianEventPeserta::query()->where('ujian_event_id', $event->id)->where('ruang_id', $ruang->ruang_id)->where('kursi', $input['kursi'])->with('santri')->first();
        $asal = UjianRuangEvent::query()->where('ujian_event_id', $event->id)->where('ruang_id', $p->ruang_id)->first();

        if ($ruang->jk_khusus !== null && $ruang->jk_khusus !== $p->santri->jk) {
            throw ValidationException::withMessages(['ruang_id' => "Ruang ini khusus {$ruang->jk_khusus->getLabel()}."]);
        }

        if ($lawan !== null && $asal?->jk_khusus !== null && $asal->jk_khusus !== $lawan->santri->jk) {
            throw ValidationException::withMessages(['kursi' => "Penghuni kursi itu tidak bisa pindah ke ruang khusus {$asal->jk_khusus->getLabel()}."]);
        }

        $sebelum = ['peserta' => [$p->id, $p->ruang_id, $p->kursi], 'lawan' => $lawan === null ? null : [$lawan->id, $lawan->ruang_id, $lawan->kursi]];
        $tempatAsal = [$p->ruang_id, $p->kursi];

        // Lepas dulu agar indeks unik (event, ruang, kursi) tidak bentrok saat bertukar.
        $lawan?->update(['ruang_id' => null, 'kursi' => null]);
        $p->update(['ruang_id' => $ruang->ruang_id, 'kursi' => (int) $input['kursi']]);
        $lawan?->update(['ruang_id' => $tempatAsal[0], 'kursi' => $tempatAsal[1]]);

        return ActionResult::ok(
            data: ['peserta_id' => $p->id, 'ditukar_dengan' => $lawan?->id],
            subject: $event,
            before: $sebelum,
            after: ['peserta' => [$p->id, $p->ruang_id, $p->kursi], 'lawan' => $lawan === null ? null : [$lawan->id, $lawan->ruang_id, $lawan->kursi]],
            message: $lawan === null ? "{$p->santri->nama} dipindah ke kursi {$p->kursi}." : "{$p->santri->nama} bertukar kursi dengan {$lawan->santri->nama}.",
        );
    }
}
