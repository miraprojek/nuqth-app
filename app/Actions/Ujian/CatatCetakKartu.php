<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\UjianEventPeserta;
use Illuminate\Validation\ValidationException;

/**
 * Catat pencetakan kartu peserta event di audit log (memuat data pribadi & kode akses). R1. PDF dibuat di luar Action.
 *
 * Input: ujian_event_id, kelas_id?, peserta_id?. Hasil: daftar id peserta yang kartunya boleh dicetak.
 */
final class CatatCetakKartu extends Action
{
    use AksesEvent;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Cetak kartu peserta ujian';
    }

    public function permission(): string
    {
        return 'ujian_event.kartu';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehEvent($actor, self::event($input['ujian_event_id'] ?? null));
    }

    public function rules(array $input): array
    {
        return ['ujian_event_id' => ['required', 'integer', self::eventAda()], 'kelas_id' => ['nullable', 'integer'], 'peserta_id' => ['nullable', 'integer']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $event = self::event($input['ujian_event_id']) ?? throw ValidationException::withMessages(['ujian_event_id' => 'Event tidak ditemukan.']);

        if (! $event->status->kartuBerlaku()) {
            throw ValidationException::withMessages(['ujian_event_id' => "Kartu hanya dicetak pada tahap Persiapan sampai Koreksi (sekarang {$event->status->getLabel()})."]);
        }

        $ids = $event->peserta()->with('kelas')
            ->when($input['kelas_id'] ?? null, fn ($q, $id) => $q->where('kelas_id', $id))
            ->when($input['peserta_id'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->get()->filter(fn (UjianEventPeserta $p): bool => $p->status_kelayakan->bolehIkut())
            ->sortBy(fn (UjianEventPeserta $p): string => "{$p->kelas->nama}|{$p->no_peserta}")->pluck('id')->values()->all();

        if ($ids === []) {
            throw ValidationException::withMessages(['ujian_event_id' => 'Tidak ada kartu yang bisa dicetak: peserta belum terdaftar atau semuanya ditangguhkan.']);
        }

        return ActionResult::ok(
            data: ['peserta_ids' => $ids],
            subject: $event,
            before: [],
            after: array_filter(['jumlah' => count($ids), 'kelas_id' => $input['kelas_id'] ?? null, 'peserta_id' => $input['peserta_id'] ?? null]),
            message: count($ids).' kartu dicetak.',
        );
    }
}
