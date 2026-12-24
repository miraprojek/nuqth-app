<?php

namespace App\Mcp\Tools\Akademik;

use App\Api\Format;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\UjianEvent;
use App\Queries\Ujian\KesiapanEvent;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class UjianKesiapan extends AgentTool
{
    protected string $name = 'ujian_kesiapan';

    protected string $scope = 'ujian:read';

    /** @var list<string> */
    protected array $izin = ['ujian_event.view'];

    protected string $description = 'Skor kesiapan satu event ujian (0–100), butir yang belum lengkap, dan temuan radar bentrok. Temuan merah menahan event sampai dibereskan.';

    protected function parameter(JsonSchema $schema): array
    {
        return ['ujian_event_id' => $schema->integer()->required(), 'limit' => $schema->integer()->min(1)->max(50)];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $e = UjianEvent::query()->findOrFail((int) $request->get('ujian_event_id'));
        $k = KesiapanEvent::untuk($e);
        $merah = count(array_filter($k['radar'], fn (array $t): bool => $t['tingkat'] === 'merah'));

        return HasilTool::ok(['event' => Format::rujukan($e), 'status' => $e->status->value, 'skor' => $k['skor'],
            'butir' => array_map(fn (array $b): array => ['label' => $b['label'], 'persen' => (int) round($b['rasio'] * 100), 'ket' => $b['ket']], $k['butir']),
            'radar' => ['merah' => $merah, 'kuning' => count($k['radar']) - $merah, 'temuan' => array_map(fn (array $t): array => array_diff_key($t, ['jadwal_id' => 1]), array_slice($k['radar'], 0, $this->batas($request, 20, 50)))]],
            warnings: $merah === 0 ? [] : ["Ada {$merah} bentrok merah yang harus dibereskan."]);
    }
}
