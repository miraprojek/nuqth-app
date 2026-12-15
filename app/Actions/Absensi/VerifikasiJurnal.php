<?php

namespace App\Actions\Absensi;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\JurnalMengajar;
use App\Models\Kelas;
use App\Support\AksesUnit;
use Illuminate\Validation\ValidationException;

/**
 * Verifikasi jurnal mengajar oleh wakil kurikulum, satu atau banyak sekaligus (SPEC §6.4). R1.
 *
 * Input: jurnal_ids[], catatan? Jurnal yang sudah diverifikasi dilewati.
 */
final class VerifikasiJurnal extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Verifikasi jurnal mengajar';
    }

    public function permission(): string
    {
        return 'jurnal.verifikasi';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if (! parent::authorize($actor, $input)) {
            return false;
        }

        $ids = array_filter((array) ($input['jurnal_ids'] ?? []), 'is_numeric');
        $kelasIds = JurnalMengajar::query()->withoutGlobalScopes()->whereIn('id', $ids)->pluck('kelas_id')->unique();
        $unitIds = Kelas::query()->withoutGlobalScopes()->whereIn('id', $kelasIds)->pluck('unit_id');

        return $unitIds->every(fn (mixed $u): bool => AksesUnit::boleh($actor, (int) $u));
    }

    public function rules(array $input): array
    {
        return [
            'jurnal_ids' => ['required', 'array', 'min:1', 'max:500'],
            'jurnal_ids.*' => ['integer', 'distinct', 'exists:jurnal_mengajar,id'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $jurnal = JurnalMengajar::query()->withoutGlobalScopes()->whereIn('id', $input['jurnal_ids'])->whereNull('diverifikasi_pada')->get();

        if ($jurnal->isEmpty()) {
            throw ValidationException::withMessages(['jurnal_ids' => 'Semua jurnal yang dipilih sudah diverifikasi.']);
        }

        $pada = now();

        JurnalMengajar::query()->withoutGlobalScopes()->whereIn('id', $jurnal->pluck('id'))->update([
            'diverifikasi_oleh' => $actor->userId,
            'diverifikasi_pada' => $pada,
            'catatan_verifikasi' => ($input['catatan'] ?? null) ?: null,
            'updated_by' => $actor->userId,
            'updated_at' => $pada,
        ]);

        $lewati = count($input['jurnal_ids']) - $jurnal->count();

        return ActionResult::ok(
            data: ['diverifikasi' => $jurnal->count(), 'dilewati' => $lewati],
            subject: $jurnal->count() === 1 ? $jurnal->first() : null,
            before: ['diverifikasi_pada' => null],
            after: ['jurnal_ids' => $jurnal->pluck('id')->all(), 'diverifikasi_pada' => $pada->toDateTimeString(), 'catatan' => $input['catatan'] ?? null],
            warnings: $lewati > 0 ? ["{$lewati} jurnal sudah diverifikasi sebelumnya dan dilewati."] : [],
            message: "{$jurnal->count()} jurnal diverifikasi.",
        );
    }
}
