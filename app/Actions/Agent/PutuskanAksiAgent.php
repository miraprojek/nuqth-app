<?php

namespace App\Actions\Agent;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Agent\Actor;
use App\Agent\ResultStatus;
use App\Agent\Risk;
use App\Mcp\AgentKonteks;
use App\Models\AgentAksi;
use App\Models\AgentToken;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Manusia menyetujui/menolak aksi R2 yang diajukan AI agent (SPEC §13.5, D-127). R3: tidak pernah tersedia untuk agent.
 *
 * Penyetuju wajib memegang `agent.setujui` **dan** izin Action asal. Setuju → Action asal divalidasi ulang dan dijalankan
 * lewat ActionRunner atas nama token (izin penanggung jawab ∩ skop) dengan `agentAksiId`, sehingga audit mencatat
 * `agent_aksi_id` & `disetujui_oleh`. Hasil: `dieksekusi` atau `gagal` (alasan dicatat). Tolak → catatan wajib.
 *
 * Input: agent_aksi_id, keputusan (setuju|tolak), catatan?
 */
final class PutuskanAksiAgent extends Action
{
    public function __construct(private readonly ActionRunner $runner) {}

    public function risk(): Risk
    {
        return Risk::R3;
    }

    public function title(): string
    {
        return 'Putuskan aksi AI agent';
    }

    public function permission(): string
    {
        return 'agent.setujui';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        if ($actor->isAgent() || ! parent::authorize($actor, $input)) {
            return false;
        }

        $aksi = AgentAksi::query()->find(self::id($input, 'agent_aksi_id'));

        if ($aksi === null) {
            return true; // biar validasi yang menolak
        }

        $izinAsal = class_exists($aksi->action_class) ? app($aksi->action_class)->permission() : null;

        return $izinAsal === null || $actor->can($izinAsal);
    }

    public function rules(array $input): array
    {
        return [
            'agent_aksi_id' => ['required', 'integer', 'exists:agent_aksi,id'],
            'keputusan' => ['required', Rule::in(['setuju', 'tolak'])],
            'catatan' => [($input['keputusan'] ?? null) === 'tolak' ? 'required' : 'nullable', 'string', 'max:1000'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $aksi = AgentAksi::query()->lockForUpdate()->findOrFail((int) $input['agent_aksi_id']);

        if (! $aksi->masihMenunggu()) {
            return ActionResult::rejected('Aksi ini sudah diputuskan, dibatalkan, atau kedaluwarsa.');
        }

        $sebelum = ['status' => $aksi->status];
        $catatan = isset($input['catatan']) ? trim((string) $input['catatan']) : null;

        if ($input['keputusan'] === 'tolak') {
            $aksi->forceFill(['status' => AgentAksi::DITOLAK, 'diputuskan_oleh' => $actor->userId, 'diputuskan_pada' => now(), 'catatan' => $catatan])->save();

            return ActionResult::ok(data: ['id' => $aksi->id, 'status' => $aksi->status], subject: $aksi, before: $sebelum,
                after: ['status' => $aksi->status], message: 'Aksi agent ditolak.');
        }

        [$status, $hasil, $pesan] = $this->eksekusi($aksi, (int) $actor->userId);

        $aksi->forceFill(['status' => $status, 'diputuskan_oleh' => $actor->userId, 'diputuskan_pada' => now(), 'catatan' => $catatan, 'hasil' => $hasil])->save();

        return ActionResult::ok(data: ['id' => $aksi->id, 'status' => $status, 'hasil' => $hasil], subject: $aksi, before: $sebelum,
            after: ['status' => $status], message: $pesan);
    }

    /** @return array{0: string, 1: array<string, mixed>, 2: string} */
    private function eksekusi(AgentAksi $aksi, int $penyetujuId): array
    {
        $token = AgentToken::query()->find($aksi->agent_token_id);

        if ($token === null || ! $token->aktif()) {
            return [AgentAksi::GAGAL, ['pesan' => 'Token agent sudah dicabut atau kedaluwarsa.'], 'Aksi gagal: token agent tidak lagi berlaku.'];
        }

        if (! class_exists($aksi->action_class) || ! is_subclass_of($aksi->action_class, Action::class)) {
            return [AgentAksi::GAGAL, ['pesan' => 'Jenis aksi tidak dikenal.'], 'Aksi gagal: jenis aksi tidak dikenal.'];
        }

        $agent = AgentKonteks::dariToken($token)->actor->untukAksiDisetujui($aksi->id, $penyetujuId);

        try {
            $hasil = $this->runner->run(app($aksi->action_class), $agent, $aksi->input);
        } catch (ValidationException $e) {
            return [AgentAksi::GAGAL, ['pesan' => collect($e->errors())->flatten()->implode(' ')], 'Aksi gagal: data tidak lagi valid.'];
        } catch (AuthorizationException) {
            return [AgentAksi::GAGAL, ['pesan' => 'Penanggung jawab token tidak lagi memiliki izin.'], 'Aksi gagal: izin tidak cukup.'];
        } catch (Throwable $e) {
            report($e);

            return [AgentAksi::GAGAL, ['pesan' => 'Galat saat menjalankan aksi.'], 'Aksi gagal dijalankan.'];
        }

        if ($hasil->status !== ResultStatus::Ok) {
            return [AgentAksi::GAGAL, ['pesan' => (string) $hasil->message], 'Aksi gagal: '.$hasil->message];
        }

        return [AgentAksi::DIEKSEKUSI, array_filter(['pesan' => $hasil->message, 'data' => $hasil->data]), 'Aksi agent disetujui dan dijalankan.'];
    }
}
