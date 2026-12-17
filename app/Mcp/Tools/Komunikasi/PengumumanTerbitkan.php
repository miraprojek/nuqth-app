<?php

namespace App\Mcp\Tools\Komunikasi;

use App\Actions\Komunikasi\Pengumuman\TerbitkanPengumuman;
use App\Agent\Risk;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\Pengumuman;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class PengumumanTerbitkan extends AgentTool
{
    protected string $name = 'pengumuman_terbitkan';

    protected string $scope = 'pengumuman:publish';

    protected Risk $risk = Risk::R2;

    protected string $description = 'AJUKAN penerbitan draf pengumuman (siaran massal). Selalu R2 → Antrean Persetujuan dengan pratinjau jumlah penerima. Maks 1 siaran menunggu per jam per token.';

    protected function parameter(JsonSchema $schema): array
    {
        return ['pengumuman_id' => $schema->integer()->required()];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $p = Pengumuman::query()->findOrFail((int) $request->get('pengumuman_id'));
        $konteks->ringkasan = "Terbitkan pengumuman \"{$p->judul}\"";

        return $this->jalankan($request, TerbitkanPengumuman::class, ['pengumuman_id' => $p->id], Risk::R2);
    }
}
