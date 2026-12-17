<?php

namespace App\Mcp\Tools\Agent;

use App\Agent\AntreanAgent;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\AgentAksi;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class AgentAksiStatus extends AgentTool
{
    protected string $name = 'agent_aksi_status';

    protected string $scope = 'agent:self';

    protected string $description = 'Status pengajuan R2 milik token ini (menunggu/dieksekusi/ditolak/gagal/dibatalkan/kedaluwarsa). Tanpa agent_aksi_id → 10 pengajuan terakhir.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'agent_aksi_id' => $schema->integer()->description('Id dari approval.agent_action_id.'),
            'limit' => $schema->integer()->min(1)->max(25),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $q = AgentAksi::query()->where('agent_token_id', $konteks->token->id);
        $format = fn (AgentAksi $a): array => [
            'id' => $a->id, 'tool' => $a->tool, 'ringkasan' => $a->ringkasan, 'risiko' => $a->risiko, 'status' => $a->status,
            'dibuat_pada' => $a->created_at->toIso8601String(), 'kedaluwarsa_pada' => $a->kedaluwarsa_pada->toIso8601String(),
            'diputuskan_pada' => $a->diputuskan_pada?->toIso8601String(), 'hasil' => $a->hasil, 'url' => AntreanAgent::tautan($a),
        ];

        if ($request->get('agent_aksi_id') !== null) {
            $a = $q->findOrFail((int) $request->get('agent_aksi_id'));

            return HasilTool::ok($format($a), untrusted: $a->catatan !== null ? [HasilTool::takTepercaya('catatan_penyetuju', $a->catatan)] : []);
        }

        return HasilTool::ok($q->latest('id')->limit($this->batas($request))->get()->map($format)->all());
    }
}
