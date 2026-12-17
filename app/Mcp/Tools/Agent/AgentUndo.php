<?php

namespace App\Mcp\Tools\Agent;

use App\Actions\Agent\UrungkanAksiAgent;
use App\Agent\Risk;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class AgentUndo extends AgentTool
{
    protected string $name = 'agent_undo';

    protected string $scope = 'agent:self';

    protected Risk $risk = Risk::R1;

    protected string $description = 'Urungkan aksi R1 token ini dalam 24 jam (didukung: draf pengumuman, setoran hafalan). audit_log_id ada di hasil aksi atau agent_aksi_status.';

    protected function parameter(JsonSchema $schema): array
    {
        return ['audit_log_id' => $schema->integer()->required()];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        return $this->jalankan($request, UrungkanAksiAgent::class, ['audit_log_id' => $request->get('audit_log_id')]);
    }
}
