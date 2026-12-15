<?php

namespace App\Actions\Akademik;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\KalenderEvent;
use Illuminate\Validation\Rule;

/**
 * Menghapus (soft delete) agenda kalender akademik. R1 (bisa dipulihkan).
 */
final class HapusAgendaKalender extends Action
{
    use AturanAgendaKalender, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Hapus agenda kalender';
    }

    public function permission(): string
    {
        return 'kalender.delete';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehAksesAgenda($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'agenda_id' => ['required', 'integer', Rule::exists('kalender_events', 'id')->whereNull('deleted_at')],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $agenda = KalenderEvent::query()->findOrFail($input['agenda_id']);
        $before = $this->nilaiModel($agenda, KalenderEvent::KOLOM);

        $agenda->delete();

        return ActionResult::ok(
            data: ['id' => $agenda->id],
            subject: $agenda,
            before: $before,
            after: ['deleted_at' => now()->toDateTimeString()],
        );
    }
}
