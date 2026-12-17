<?php

namespace App\Mcp\Tools\Akademik;

use App\Actions\Absensi\PutuskanIzinSantri;
use App\Agent\Risk;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\IzinSantri;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class IzinSantriPutuskan extends AgentTool
{
    protected string $name = 'izin_santri_putuskan';

    protected string $scope = 'izin_santri:decide';

    protected Risk $risk = Risk::R2;

    protected string $description = 'AJUKAN keputusan izin santri (setujui/tolak/batal). Selalu R2 → Antrean Persetujuan Agent; alasan wajib bila tolak/batal.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'izin_id' => $schema->integer()->required(),
            'keputusan' => $schema->string()->enum(['setujui', 'tolak', 'batal'])->required(),
            'alasan_keputusan' => $schema->string()->max(255),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $izin = IzinSantri::query()->with('santri')->findOrFail((int) $request->get('izin_id'));
        $konteks->ringkasan = ucfirst((string) $request->get('keputusan'))." izin {$izin->jenis->value} {$izin->santri->nama} ({$izin->nomor})";

        return $this->jalankan($request, PutuskanIzinSantri::class, [
            'izin_id' => $izin->id, 'keputusan' => $request->get('keputusan'), 'alasan' => $request->get('alasan_keputusan'),
        ], Risk::R2);
    }
}
