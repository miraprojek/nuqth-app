<?php

namespace App\Mcp\Tools\Santri;

use App\Actions\Santri\UbahSantri;
use App\Agent\Risk;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class SantriUbahStatus extends AgentTool
{
    protected string $name = 'santri_ubah_status';

    protected string $scope = 'santri:status';

    protected Risk $risk = Risk::R2;

    protected string $description = 'AJUKAN perubahan status santri aktif ↔ cuti. Selalu masuk Antrean Persetujuan Agent (R2); tidak berubah sebelum manusia menyetujui. Mutasi/lulus/keluar tidak tersedia.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'santri_id' => $schema->integer()->required(),
            'status' => $schema->string()->enum(['aktif', 'cuti'])->required(),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $s = SantriTerjangkau::temukan($konteks, (int) $request->get('santri_id'));
        $konteks->ringkasan = "Ubah status {$s->nama} ({$s->nis}) dari {$s->status->value} menjadi ".$request->get('status');

        return $this->jalankan($request, UbahSantri::class, [
            'santri_id' => $s->id, 'unit_id' => $s->unit_id, 'nis' => $s->nis, 'nama' => $s->nama, 'jk' => $s->jk->value,
            'status' => (string) $request->get('status'),
        ], Risk::R2);
    }
}
