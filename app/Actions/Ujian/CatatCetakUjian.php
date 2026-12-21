<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Catat setiap unduhan dokumen pusat cetak ujian di audit log (Tahap 12C-2). R1. Dokumen dibuat di luar Action.
 * Izin tambahan per jenis dokumen ada di {@see self::IZIN}; jenis lain cukup `ujian_event.view`.
 *
 * Input: ujian_event_id, jenis, format?, rincian? (filter: kelas, ruang, tanggal, dst.).
 */
final class CatatCetakUjian extends Action
{
    use AksesEvent;

    /** @var array<string, string> jenis → izin tambahan */
    public const IZIN = [
        'honor' => 'ujian_event.honor',
        'nominatif' => 'ujian_event.honor',
        'rab' => 'ujian_event.honor',
        'kartu-lisan' => 'ujian_event.kartu',
        'leger' => 'nilai.view',
        'rekap-nilai' => 'nilai.view',
    ];

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Unduh dokumen ujian';
    }

    public function permission(): string
    {
        return 'ujian_event.view';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $tambahan = self::IZIN[(string) ($input['jenis'] ?? '')] ?? null;

        return parent::authorize($actor, $input)
            && ($tambahan === null || $actor->can($tambahan))
            && $this->bolehEvent($actor, self::event($input['ujian_event_id'] ?? null));
    }

    public function rules(array $input): array
    {
        return [
            'ujian_event_id' => ['required', 'integer', self::eventAda()],
            'jenis' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9-]+$/'],
            'format' => ['sometimes', Rule::in(['pdf', 'xlsx', 'ics'])],
            'rincian' => ['sometimes', 'array'],
            'rincian.*' => ['nullable', 'scalar'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $event = self::event($input['ujian_event_id']) ?? throw ValidationException::withMessages(['ujian_event_id' => 'Event tidak ditemukan.']);

        return ActionResult::ok(
            data: ['id' => $event->id],
            subject: $event,
            before: [],
            after: array_filter(['jenis' => $input['jenis'], 'format' => $input['format'] ?? 'pdf', 'rincian' => $input['rincian'] ?? null]),
            message: 'Dokumen diunduh.',
        );
    }
}
