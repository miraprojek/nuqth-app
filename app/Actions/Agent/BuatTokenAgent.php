<?php

namespace App\Actions\Agent;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Api\Skop;
use App\Models\AgentToken;
use App\Models\User;
use Illuminate\Validation\Rule;

/**
 * Buat token agent MCP (SPEC §13.3, D-125). Nilai polos `nqa_…` hanya dikembalikan sekali di `data.token`
 * (audit memasking kunci bernama token); yang disimpan hanya SHA-256-nya. Masa berlaku maks. 90 hari. R3.
 *
 * Input: nama, penanggung_jawab_id, skop[], unit_ids[]?, risiko_maks (R0|R1), kuota_panggilan_harian, kuota_tulis_harian, ip_diizinkan[]?, masa_hari (1–90)
 */
final class BuatTokenAgent extends Action
{
    public const MAKS_HARI = 90;

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Buat token AI agent';
    }

    public function permission(): string
    {
        return 'agent.kelola';
    }

    public function rules(array $input): array
    {
        return [
            'nama' => ['required', 'string', 'max:120'],
            'penanggung_jawab_id' => ['required', 'integer', Rule::exists('users', 'id')->where('status', User::STATUS_AKTIF)],
            'skop' => ['required', 'array', 'min:1'],
            'skop.*' => ['string', Rule::in(array_values(array_filter(Skop::kode(), fn (string $s): bool => $s !== 'notifikasi:poll')))],
            'unit_ids' => ['nullable', 'array'],
            'unit_ids.*' => ['integer', 'exists:units,id'],
            'risiko_maks' => ['required', Rule::in([Risk::R0->value, Risk::R1->value])],
            'kuota_panggilan_harian' => ['required', 'integer', 'min:1', 'max:100000'],
            'kuota_tulis_harian' => ['required', 'integer', 'min:0', 'max:10000'],
            'ip_diizinkan' => ['nullable', 'array'],
            'ip_diizinkan.*' => ['ip'],
            'masa_hari' => ['required', 'integer', 'min:1', 'max:'.self::MAKS_HARI],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $polos = AgentToken::buatNilai();

        $token = AgentToken::query()->create([
            'nama' => trim((string) $input['nama']),
            'token_hash' => AgentToken::hash($polos),
            'awalan' => mb_substr($polos, 0, 10),
            'penanggung_jawab_id' => (int) $input['penanggung_jawab_id'],
            'skop' => array_values(array_unique($input['skop'])),
            'unit_ids' => isset($input['unit_ids']) && $input['unit_ids'] !== [] ? array_map('intval', $input['unit_ids']) : null,
            'risiko_maks' => $input['risiko_maks'],
            'kuota_panggilan_harian' => (int) $input['kuota_panggilan_harian'],
            'kuota_tulis_harian' => (int) $input['kuota_tulis_harian'],
            'ip_diizinkan' => isset($input['ip_diizinkan']) && $input['ip_diizinkan'] !== [] ? array_values($input['ip_diizinkan']) : null,
            'kedaluwarsa_pada' => now()->addDays((int) $input['masa_hari']),
        ]);

        return ActionResult::ok(
            data: ['id' => $token->id, 'token' => $polos, 'awalan' => $token->awalan],
            subject: $token,
            before: [],
            after: ['nama' => $token->nama, 'skop' => $token->skop, 'risiko_maks' => $token->risiko_maks->value, 'kedaluwarsa_pada' => $token->kedaluwarsa_pada?->toDateString()],
            message: 'Token agent dibuat. Salin sekarang — token tidak akan ditampilkan lagi.',
        );
    }
}
