<?php

namespace App\Actions\Ujian;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusNaskah;
use App\Models\UjianNaskah;
use App\Support\Ujian\AksesNaskah;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Penelaah memutuskan naskah (Tahap 12C-2, D-153): mulai telaah, minta revisi (wajib catatan), atau setujui. Naskah
 * yang sudah disetujui boleh dikembalikan ke revisi selama belum digandakan. Penelaah tidak boleh menelaah naskahnya
 * sendiri. R2: menentukan soal yang dipakai ujian resmi.
 *
 * Input: ujian_naskah_id, keputusan (review|revisi|setujui), catatan?.
 */
final class TelaahNaskah extends Action
{
    use AksesEvent;

    private const BOLEH = [
        'review' => ['dikirim'],
        'revisi' => ['dikirim', 'review', 'disetujui'],
        'setujui' => ['dikirim', 'review'],
    ];

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Telaah naskah soal';
    }

    public function permission(): string
    {
        return 'ujian_naskah.telaah';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $naskah = UjianNaskah::query()->with('jadwal')->find($input['ujian_naskah_id'] ?? 0);

        return parent::authorize($actor, $input) && $this->bolehEvent($actor, $naskah === null ? null : self::event($naskah->jadwal->ujian_event_id));
    }

    public function rules(array $input): array
    {
        return [
            'ujian_naskah_id' => ['required', 'integer', 'exists:ujian_naskah,id'],
            'keputusan' => ['required', Rule::in(array_keys(self::BOLEH))],
            'catatan' => [Rule::requiredIf(($input['keputusan'] ?? null) === 'revisi'), 'nullable', 'string', 'max:1000'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $naskah = UjianNaskah::query()->with('jadwal.mapel')->findOrFail($input['ujian_naskah_id']);
        $event = self::event($naskah->jadwal->ujian_event_id) ?? throw ValidationException::withMessages(['ujian_naskah_id' => 'Event tidak ditemukan.']);
        self::pastikanBelumSelesai($event, 'ujian_naskah_id');
        $keputusan = (string) $input['keputusan'];
        $pegawai = AksesNaskah::pegawaiId($actor);

        if (! in_array($naskah->status->value, self::BOLEH[$keputusan], true)) {
            throw ValidationException::withMessages(['keputusan' => "Naskah berstatus {$naskah->status->getLabel()} tidak bisa diberi keputusan ini."]);
        }

        if ($pegawai !== null && $pegawai === $naskah->pembuat_id && ! $actor->hasAllPermissions()) {
            throw ValidationException::withMessages(['keputusan' => 'Penyusun tidak boleh menelaah naskahnya sendiri.']);
        }

        if (($naskah->berkas ?? []) === []) {
            throw ValidationException::withMessages(['ujian_naskah_id' => 'Belum ada berkas naskah untuk ditelaah.']);
        }

        $status = match ($keputusan) {
            'review' => StatusNaskah::Review,
            'revisi' => StatusNaskah::Revisi,
            default => StatusNaskah::Disetujui,
        };
        $sebelum = $naskah->status->value;
        $riwayat = $naskah->riwayat ?? [];
        $riwayat[] = ['status' => $status->value, 'catatan' => $input['catatan'] ?? null, 'pada' => now()->toIso8601String(), 'oleh' => $actor->userId];
        $naskah->update(['status' => $status, 'riwayat' => $riwayat, 'penelaah_id' => $naskah->penelaah_id ?? $pegawai]);

        return ActionResult::ok(data: ['id' => $naskah->id, 'status' => $status->value], subject: $naskah, before: ['status' => $sebelum],
            after: ['status' => $status->value, 'catatan' => $input['catatan'] ?? null], message: "Naskah {$naskah->jadwal->mapel->nama}: {$status->getLabel()}.");
    }
}
