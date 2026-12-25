<?php

namespace App\Mcp\Tools\Akademik;

use App\Actions\Akademik\Rapor\CetakRaporKelas;
use App\Agent\Risk;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class RaporBuatDrafPdf extends AgentTool
{
    protected string $name = 'rapor_buat_draf_pdf';

    protected string $scope = 'rapor:draft';

    protected Risk $risk = Risk::R1;

    protected string $description = 'Buat PDF rapor satu kelas di antrean. Tidak menerbitkan rapor; berkas diunduh manusia di halaman Rapor Kelas. Periksa dulu dengan rapor_status_kesiapan.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'kelas_id' => $schema->integer()->required(),
            'semester' => $schema->integer()->min(1)->max(2)->required(),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        return $this->jalankan($request, CetakRaporKelas::class, $this->ambil($request, ['kelas_id', 'semester']));
    }
}
