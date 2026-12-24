<?php

namespace App\Mcp\Tools\Potensi;

use App\Actions\Potensi\Sesi\BuatSesiPotensi;
use App\Agent\Risk;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class PotensiDrafSesi extends AgentTool
{
    protected string $name = 'potensi_draf_sesi';

    protected string $scope = 'potensi:draft';

    protected Risk $risk = Risk::R1;

    protected string $description = 'SENSITIF (diaudit). Buat sesi angket potensi berstatus DRAFT. Pengaktifan sesi hanya oleh manusia di panel.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'unit_id' => $schema->integer()->required(),
            'tahun_ajaran_id' => $schema->integer()->required(),
            'semester' => $schema->integer()->min(1)->max(2)->required(),
            'instrumen_id' => $schema->integer()->required(),
            'nama' => $schema->string()->max(150)->required(),
            'kelas_ids' => $schema->array()->items($schema->integer())->required(),
            'mulai' => $schema->string()->format('date-time'),
            'selesai' => $schema->string()->format('date-time'),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        return $this->jalankan($request, BuatSesiPotensi::class, $this->ambil($request, ['unit_id', 'tahun_ajaran_id', 'semester', 'instrumen_id', 'nama', 'kelas_ids', 'mulai', 'selesai']));
    }
}
