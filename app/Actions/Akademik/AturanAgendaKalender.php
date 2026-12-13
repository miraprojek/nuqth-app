<?php

namespace App\Actions\Akademik;

use App\Agent\Actor;
use App\Enums\JenisKalender;
use App\Models\KalenderEvent;
use App\Support\AksesUnit;
use Illuminate\Validation\Rule;

/**
 * Aturan bersama Action agenda kalender akademik.
 */
trait AturanAgendaKalender
{
    /**
     * @return array<string, mixed>
     */
    protected function aturanAgenda(bool $wajib): array
    {
        $req = $wajib ? 'required' : 'sometimes';

        return [
            'unit_id' => ['sometimes', 'nullable', 'integer', Rule::exists('units', 'id')->whereNull('deleted_at')],
            'tanggal_mulai' => [$req, 'date'],
            'tanggal_selesai' => [$req, 'date', 'after_or_equal:tanggal_mulai'],
            'jenis' => [$req, Rule::enum(JenisKalender::class)],
            'judul' => [$req, 'string', 'max:150'],
            'keterangan' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * Agenda lintas unit (unit_id null) hanya untuk pemegang akses semua unit.
     *
     * @param  array<string, mixed>  $input
     */
    protected function bolehAksesAgenda(Actor $actor, array $input): bool
    {
        if (isset($input['agenda_id']) && is_numeric($input['agenda_id'])) {
            $agenda = KalenderEvent::withoutGlobalScope('unit')->find((int) $input['agenda_id']);

            if ($agenda !== null && ! AksesUnit::boleh($actor, $agenda->unit_id)) {
                return false;
            }

            if (! array_key_exists('unit_id', $input)) {
                return true;
            }
        }

        $unitId = $input['unit_id'] ?? null;

        return AksesUnit::boleh($actor, is_numeric($unitId) ? (int) $unitId : null);
    }
}
