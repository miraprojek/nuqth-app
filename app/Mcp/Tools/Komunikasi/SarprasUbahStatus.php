<?php

namespace App\Mcp\Tools\Komunikasi;

use App\Actions\Sarpras\TanganiKerusakan;
use App\Agent\Risk;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class SarprasUbahStatus extends AgentTool
{
    protected string $name = 'sarpras_ubah_status';

    protected string $scope = 'sarpras:write';

    protected Risk $risk = Risk::R1;

    protected string $description = 'Perbarui laporan kerusakan: tugaskan (petugas_id), kerjakan, selesai (catatan wajib), tolak (catatan wajib). Biaya rupiah bulat opsional.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'laporan_kerusakan_id' => $schema->integer()->required(),
            'aksi' => $schema->string()->enum(['tugaskan', 'kerjakan', 'selesai', 'tolak'])->required(),
            'petugas_id' => $schema->integer()->description('User id petugas (wajib untuk tugaskan).'),
            'target_selesai' => $schema->string()->format('date'),
            'catatan' => $schema->string()->max(2000),
            'biaya' => $schema->integer()->min(0),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $kolom = ['laporan_kerusakan_id', 'aksi', 'petugas_id', 'target_selesai', 'catatan', 'biaya'];

        return $this->jalankan($request, TanganiKerusakan::class, array_filter(array_intersect_key($request->all(), array_flip($kolom)), fn (mixed $v): bool => $v !== null));
    }
}
