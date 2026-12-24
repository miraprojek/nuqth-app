<?php

namespace App\Mcp\Tools\Pembinaan;

use App\Actions\Bk\BuatDrafSuratPanggilan;
use App\Agent\Risk;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class BkDrafSuratPanggilan extends AgentTool
{
    protected string $name = 'bk_draf_surat_panggilan';

    protected string $scope = 'bk:write';

    protected Risk $risk = Risk::R1;

    protected string $description = 'SENSITIF (diaudit). Buat DRAF surat panggilan wali. Penerbitan bernomor dan pengiriman dilakukan manusia di panel.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'santri_id' => $schema->integer()->required(),
            'perihal' => $schema->string()->max(200)->required(),
            'alasan_panggilan' => $schema->string()->min(5)->max(2000)->required(),
            'jadwal_panggil' => $schema->string()->format('date-time'),
            'tempat' => $schema->string()->max(150),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        return $this->jalankan($request, BuatDrafSuratPanggilan::class,
            [...$this->ambil($request, ['santri_id', 'perihal', 'jadwal_panggil', 'tempat']), 'alasan' => $request->get('alasan_panggilan')]);
    }
}
