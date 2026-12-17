<?php

namespace App\Mcp\Tools\Sistem;

use App\Api\Format;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\RaporPondokSnapshot;
use App\Support\AksesUnit;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class RaporPondok extends AgentTool
{
    protected string $name = 'rapor_pondok';

    protected string $scope = 'laporan:read';

    protected string $description = 'Rapor Pondok (skor mutu per bidang) terbaru dan tren hingga 8 snapshot terakhir untuk cakupan unit token.';

    protected function parameter(JsonSchema $schema): array
    {
        return ['limit' => $schema->integer()->min(1)->max(8)->description('Jumlah snapshot (bawaan 4).')];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $ids = AksesUnit::ids($konteks->actor);
        $snap = RaporPondokSnapshot::query()->where('cakupan', $ids === null ? 'semua' : 'unit:'.implode(',', $ids))
            ->latest('tanggal')->limit($this->batas($request, 4, 8))->get();

        if ($snap->isEmpty()) {
            return HasilTool::ok(null, warnings: ['Belum ada snapshot Rapor Pondok untuk cakupan ini.']);
        }

        return HasilTool::ok($snap->map(fn (RaporPondokSnapshot $s): array => [
            'tanggal' => Format::tanggal($s->tanggal), 'skor' => $s->skor, 'bidang_cukup' => $s->bidang_cukup,
            'rincian' => collect($s->rincian)->map(fn (array $r, string $kode): array => ['kode' => $kode, 'skor' => $r['skor'], 'cukup' => $r['cukup']])->values()->all(),
        ])->values()->all());
    }
}
