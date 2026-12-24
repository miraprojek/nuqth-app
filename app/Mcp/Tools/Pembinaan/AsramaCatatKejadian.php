<?php

namespace App\Mcp\Tools\Pembinaan;

use App\Actions\Asrama\CatatKejadianAsrama;
use App\Agent\Risk;
use App\Enums\JenisKejadianAsrama;
use App\Enums\TingkatPelanggaran;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class AsramaCatatKejadian extends AgentTool
{
    protected string $name = 'asrama_catat_kejadian';

    protected string $scope = 'asrama:record';

    protected Risk $risk = Risk::R1;

    protected string $description = 'Catat kejadian asrama (kesehatan, keamanan, kerusakan, kebersihan, perilaku) atas nama penanggung jawab token.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'asrama_gedung_id' => $schema->integer()->required(),
            'jenis' => $schema->string()->enum(array_column(JenisKejadianAsrama::cases(), 'value'))->required(),
            'tingkat' => $schema->string()->enum(array_column(TingkatPelanggaran::cases(), 'value'))->required(),
            'judul' => $schema->string()->max(150)->required(),
            'uraian' => $schema->string()->min(5)->max(3000)->required(),
            'kamar_id' => $schema->integer(),
            'waktu' => $schema->string()->format('date-time'),
            'santri_ids' => $schema->array()->items($schema->integer())->description('Santri yang terlibat, maks. 30.'),
            'tindakan' => $schema->string()->max(1000),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        return $this->jalankan($request, CatatKejadianAsrama::class, $this->ambil($request, ['asrama_gedung_id', 'jenis', 'tingkat', 'judul', 'uraian', 'kamar_id', 'waktu', 'santri_ids', 'tindakan']));
    }
}
