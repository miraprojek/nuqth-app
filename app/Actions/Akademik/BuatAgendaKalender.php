<?php

namespace App\Actions\Akademik;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\KalenderEvent;

/**
 * Menambah agenda kalender akademik (libur, ujian, kegiatan). SPEC §6.1. R1.
 */
final class BuatAgendaKalender extends Action
{
    use AturanAgendaKalender, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Tambah agenda kalender';
    }

    public function permission(): string
    {
        return 'kalender.create';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehAksesAgenda($actor, $input);
    }

    public function rules(array $input): array
    {
        return $this->aturanAgenda(true);
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $agenda = KalenderEvent::query()->create($input);

        return ActionResult::ok(
            data: ['id' => $agenda->id],
            subject: $agenda,
            before: [],
            after: $this->nilaiModel($agenda, KalenderEvent::KOLOM),
            message: "Agenda \"{$agenda->judul}\" ditambahkan.",
        );
    }
}
