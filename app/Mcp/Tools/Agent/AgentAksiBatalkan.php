<?php

namespace App\Mcp\Tools\Agent;

use App\Actions\Agent\BatalkanAksiAgent;
use App\Agent\Risk;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class AgentAksiBatalkan extends AgentTool
{
    protected string $name = 'agent_aksi_batalkan';

    protected string $scope = 'agent:self';

    protected Risk $risk = Risk::R1;

    protected string $description = 'Batalkan pengajuan R2 milik token ini yang masih menunggu persetujuan.';

    protected function parameter(JsonSchema $schema): array
    {
        return ['agent_aksi_id' => $schema->integer()->required()];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        return $this->jalankan($request, BatalkanAksiAgent::class, ['agent_aksi_id' => $request->get('agent_aksi_id')]);
    }
}
