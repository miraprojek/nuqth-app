<?php

namespace App\Actions\Kurikulum;

use App\Actions\Action;
use App\Actions\Concerns\MengubahModel;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusRencanaAjar;
use App\Support\AksesUnit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Setujui atau kembalikan RPP / I'dad Tadris (Tahap 12B, D-141). R2. Penyusun tidak dapat memutuskan miliknya sendiri.
 *
 * Input: rencana_ajar_id, keputusan (disetujui|dikembalikan), catatan? (wajib bila dikembalikan).
 */
final class PutuskanRencanaAjar extends Action
{
    use MengelolaRencanaAjar, MengubahModel;

    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return "Putuskan RPP / I'dad Tadris";
    }

    public function permission(): string
    {
        return 'rencana_ajar.setujui';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        $rencana = self::rencana(self::id($input, 'rencana_ajar_id'));

        return parent::authorize($actor, $input) && ($rencana === null || AksesUnit::boleh($actor, self::unitKelas($rencana->kelas_id)));
    }

    public function rules(array $input): array
    {
        return [
            'rencana_ajar_id' => ['required', 'integer', Rule::exists('rencana_ajar', 'id')->whereNull('deleted_at')],
            'keputusan' => ['required', Rule::in([StatusRencanaAjar::Disetujui->value, StatusRencanaAjar::Dikembalikan->value])],
            'catatan' => ['required_if:keputusan,'.StatusRencanaAjar::Dikembalikan->value, 'nullable', 'string', 'max:500'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $rencana = self::rencana((int) $input['rencana_ajar_id']) ?? throw ValidationException::withMessages(['rencana_ajar_id' => 'Rencana ajar tidak ditemukan.']);

        if ($rencana->status !== StatusRencanaAjar::Diajukan) {
            throw ValidationException::withMessages(['rencana_ajar_id' => 'Hanya rencana ajar yang sedang diajukan yang dapat diputuskan.']);
        }

        $penyusun = array_map(intval(...), array_filter([$rencana->getAttribute('created_by'), DB::table('pegawai')->where('id', $rencana->pegawai_id)->value('user_id')]));

        if (in_array($actor->userId, $penyusun, true)) {
            throw ValidationException::withMessages(['rencana_ajar_id' => 'Penyusun tidak dapat memutuskan rencana ajarnya sendiri.']);
        }

        $status = StatusRencanaAjar::from((string) $input['keputusan']);
        [$before, $after] = $this->ubahModel($rencana, [
            'status' => $status,
            'diputuskan_oleh' => $actor->userId,
            'diputuskan_pada' => now(),
            'catatan_keputusan' => ($input['catatan'] ?? null) ?: null,
        ]);

        return ActionResult::ok(
            data: ['id' => $rencana->id],
            subject: $rencana,
            before: $before,
            after: $after,
            message: $rencana->jenis->getLabel().($status === StatusRencanaAjar::Disetujui ? ' disetujui.' : ' dikembalikan untuk diperbaiki.'),
        );
    }
}
