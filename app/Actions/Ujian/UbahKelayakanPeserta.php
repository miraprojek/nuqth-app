<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusKelayakan;
use App\Models\UjianEventPeserta;
use Illuminate\Validation\Rule;

/**
 * Tetapkan kelayakan peserta: layak, ditangguhkan, atau dispensasi, dengan alasan (D-144). R2.
 * Peserta yang ditangguhkan tidak dapat memulai CBT event dan tidak ikut tercetak kartunya.
 *
 * Input: peserta_ids[], status_kelayakan, alasan? (wajib kecuali layak).
 */
final class UbahKelayakanPeserta extends Action
{
    use AksesEvent;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Ubah kelayakan peserta ujian';
    }

    public function permission(): string
    {
        return 'ujian_event.kelayakan';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if (! parent::authorize($actor, $input)) {
            return false;
        }

        $events = UjianEventPeserta::query()->whereIn('id', array_filter((array) ($input['peserta_ids'] ?? []), is_numeric(...)))->distinct()->pluck('ujian_event_id');

        return $events->every(fn (mixed $id): bool => $this->bolehEvent($actor, self::event($id)));
    }

    public function rules(array $input): array
    {
        return [
            'peserta_ids' => ['required', 'array', 'min:1', 'max:500'],
            'peserta_ids.*' => ['integer', 'distinct', 'exists:ujian_event_peserta,id'],
            'status_kelayakan' => ['required', Rule::enum(StatusKelayakan::class)],
            'alasan' => ['required_unless:status_kelayakan,'.StatusKelayakan::Layak->value, 'nullable', 'string', 'max:300'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $status = StatusKelayakan::from((string) $input['status_kelayakan']);
        $alasan = ($input['alasan'] ?? null) ?: null;
        $before = $after = [];
        $subjek = null;

        foreach (UjianEventPeserta::query()->with('event')->whereIn('id', $input['peserta_ids'])->get() as $p) {
            self::pastikanBelumSelesai($p->event, 'peserta_ids');
            $before["peserta_{$p->id}"] = ['status' => $p->status_kelayakan->value, 'alasan' => $p->alasan_kelayakan];
            $after["peserta_{$p->id}"] = ['status' => $status->value, 'alasan' => $alasan];
            $p->update(['status_kelayakan' => $status, 'alasan_kelayakan' => $alasan, 'diputuskan_oleh' => $actor->userId, 'diputuskan_pada' => now()]);
            $subjek ??= $p;
        }

        return ActionResult::ok(data: ['jumlah' => count($after)], subject: $subjek, before: $before, after: $after, message: count($after)." peserta kini {$status->getLabel()}.");
    }
}
