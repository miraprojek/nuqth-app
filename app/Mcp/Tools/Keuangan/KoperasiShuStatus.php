<?php

namespace App\Mcp\Tools\Keuangan;

use App\Api\Format;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\KoperasiShu;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class KoperasiShuStatus extends AgentTool
{
    protected string $name = 'koperasi_shu_status';

    protected string $scope = 'koperasi:read';

    protected ?string $fitur = 'koperasi';

    /** @var list<string> */
    protected array $izin = ['keuangan.laporan'];

    protected string $description = 'Status SHU koperasi per unit dan tahun buku (rupiah bulat): total dan alokasinya. Penyusunan dan pengesahan hanya oleh manusia.';

    protected function parameter(JsonSchema $schema): array
    {
        return ['tahun' => $schema->integer()->min(2000)->max(2100), 'limit' => $schema->integer()->min(1)->max(25)];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $shu = KoperasiShu::query()->with('unit')->when($request->get('tahun'), fn ($q, $t) => $q->where('tahun', (int) $t))->latest('tahun')->latest('id')->limit($this->batas($request))->get();

        return HasilTool::ok($shu->map(fn (KoperasiShu $s): array => ['id' => $s->id, 'nomor' => $s->nomor, 'unit' => Format::rujukan($s->unit), 'tahun' => $s->tahun, 'status' => $s->status->value, 'total' => $s->total,
            'alokasi' => array_map(fn (array $a): int => $a['nominal'], $s->alokasi), 'disahkan_pada' => Format::waktu($s->disahkan_at)])->all());
    }
}
