<?php

namespace App\Mcp\Tools\Akademik;

use App\Api\Format;
use App\Enums\Hari;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\Jadwal;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class JadwalKelas extends AgentTool
{
    protected string $name = 'jadwal_kelas';

    protected string $scope = 'akademik:read';

    /** @var list<string> */
    protected array $izin = ['jadwal.view'];

    protected string $description = 'Jadwal pelajaran satu kelas (opsional satu hari: senin…ahad), urut jam ke.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'kelas_id' => $schema->integer()->required(),
            'hari' => $schema->string()->description('Nama hari, mis. senin.'),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $jadwal = Jadwal::query()->with(['kelas', 'mapelKelas.mapel', 'jamPelajaran', 'ruang'])
            ->where('kelas_id', (int) $request->get('kelas_id'))
            ->when($request->get('hari'), fn ($q, $h) => $q->where('hari', Hari::dariNama((string) $h)->value ?? 0))
            ->get()->sortBy(fn (Jadwal $j): string => $j->hari->value.sprintf('%03d', $j->jamPelajaran->urutan))->values();

        return HasilTool::ok($jadwal->map(fn (Jadwal $j): array => Format::jadwal($j))->all());
    }
}
