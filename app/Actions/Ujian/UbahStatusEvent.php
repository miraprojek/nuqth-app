<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusEvent;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Majukan/mundurkan siklus event satu langkah: Draf → Persiapan → Berlangsung → Koreksi → Selesai → Arsip (D-144). R1.
 *
 * Input: ujian_event_id, status.
 */
final class UbahStatusEvent extends Action
{
    use AksesEvent, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Ubah tahap event ujian';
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
        return ['ujian_event_id' => ['required', 'integer', self::eventAda()], 'status' => ['required', Rule::enum(StatusEvent::class)]];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $event = self::event($input['ujian_event_id']) ?? throw ValidationException::withMessages(['ujian_event_id' => 'Event tidak ditemukan.']);
        $tujuan = StatusEvent::from((string) $input['status']);

        if ($tujuan !== $event->status->berikut() && $tujuan !== $event->status->sebelumnya()) {
            throw ValidationException::withMessages(['status' => "Dari {$event->status->getLabel()} tidak bisa langsung ke {$tujuan->getLabel()}; tahap bergerak satu langkah."]);
        }

        if ($event->status === StatusEvent::Persiapan && $tujuan === StatusEvent::Berlangsung && ! $event->peserta()->exists()) {
            throw ValidationException::withMessages(['status' => 'Daftarkan peserta sebelum event dimulai.']);
        }

        [$before, $after] = $this->ubahModel($event, ['status' => $tujuan]);

        return ActionResult::ok(data: ['id' => $event->id, 'status' => $tujuan->value], subject: $event, before: $before, after: $after, message: "Event kini pada tahap {$tujuan->getLabel()}.");
    }
}
