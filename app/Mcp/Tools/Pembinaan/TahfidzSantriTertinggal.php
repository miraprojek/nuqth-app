<?php

namespace App\Mcp\Tools\Pembinaan;

use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Mcp\Tools\Santri\SantriTerjangkau;
use App\Queries\Pembinaan\ProgresTahfidz;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class TahfidzSantriTertinggal extends AgentTool
{
    protected string $name = 'tahfidz_santri_tertinggal';

    protected string $scope = 'tahfidz:read';

    /** @var list<string> */
    protected array $izin = ['tahfidz.view'];

    protected string $description = 'Santri aktif yang hafalannya tertinggal dari target (status danger, lalu warn), opsional per kelas. Diurutkan selisih terbesar.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'kelas_id' => $schema->integer(),
            'limit' => $schema->integer()->min(1)->max(50),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $santri = SantriTerjangkau::kueri($konteks)->with('kelas')->where('status', 'aktif')
            ->when($request->get('kelas_id'), fn ($q, $id) => $q->where('kelas_id', (int) $id))->limit(1000)->get();

        $tertinggal = collect(app(ProgresTahfidz::class)->daftar($santri))
            ->filter(fn (array $r): bool => in_array($r['status'], ['danger', 'warn'], true))
            ->sortBy(fn (array $r): float => ($r['persen_target'] ?? 0) - ($r['persen_seharusnya'] ?? 0))
            ->take($this->batas($request, 20, 50))
            ->map(fn (array $r): array => array_intersect_key($r, array_flip(['santri_id', 'nama', 'nis', 'kelas', 'target', 'persen_target', 'persen_seharusnya', 'status', 'setoran_terakhir'])))
            ->values()->all();

        return HasilTool::ok($tertinggal, nextSteps: $tertinggal === [] ? [] : ['Pertimbangkan jadwal murajaah tambahan; catat setoran lewat tahfidz_catat_setoran.']);
    }
}
