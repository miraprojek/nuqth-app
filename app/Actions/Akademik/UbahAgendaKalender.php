<?php

namespace App\Actions\Akademik;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\KalenderEvent;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/**
 * Mengubah agenda kalender akademik. R1.
 */
final class UbahAgendaKalender extends Action
{
    use AturanAgendaKalender, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Ubah agenda kalender';
    }

    public function permission(): string
    {
        return 'kalender.update';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehAksesAgenda($actor, $input);
    }

    public function rules(array $input): array
    {
        $rules = [
            'agenda_id' => ['required', 'integer', Rule::exists('kalender_events', 'id')->whereNull('deleted_at')],
            ...$this->aturanAgenda(false),
        ];

        // Tanggal selesai dibandingkan dengan tanggal mulai lama bila hanya salah satu yang diubah.
        if (! array_key_exists('tanggal_mulai', $input) && is_numeric($input['agenda_id'] ?? null)) {
            $mulai = KalenderEvent::withoutGlobalScope('unit')->whereKey((int) $input['agenda_id'])->value('tanggal_mulai');

            if ($mulai !== null) {
                $rules['tanggal_selesai'] = ['sometimes', 'date', 'after_or_equal:'.substr((string) $mulai, 0, 10)];
            }
        }

        return $rules;
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $agenda = KalenderEvent::query()->findOrFail($input['agenda_id']);

        [$before, $after] = $this->ubahModel($agenda, Arr::except($input, 'agenda_id'));

        return ActionResult::ok(
            data: ['id' => $agenda->id, 'changed' => array_keys($after)],
            subject: $after === [] ? null : $agenda,
            before: $before,
            after: $after,
            warnings: $after === [] ? ['Tidak ada perubahan.'] : [],
        );
    }
}
