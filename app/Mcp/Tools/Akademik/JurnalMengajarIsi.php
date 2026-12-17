<?php

namespace App\Mcp\Tools\Akademik;

use App\Actions\Absensi\IsiJurnalMengajar;
use App\Agent\Risk;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class JurnalMengajarIsi extends AgentTool
{
    protected string $name = 'jurnal_mengajar_isi';

    protected string $scope = 'jurnal_mengajar:write';

    protected Risk $risk = Risk::R1;

    protected string $description = 'Isi jurnal mengajar satu sesi (jadwal_id + tanggal) atas nama penanggung jawab token: materi wajib, catatan opsional.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'jadwal_id' => $schema->integer()->required(),
            'tanggal' => $schema->string()->format('date')->required(),
            'materi' => $schema->string()->min(3)->max(500)->required(),
            'catatan' => $schema->string()->max(2000),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        return $this->jalankan($request, IsiJurnalMengajar::class, [
            'jadwal_id' => $request->get('jadwal_id'), 'tanggal' => $request->get('tanggal'),
            'materi' => $request->get('materi'), 'catatan' => $request->get('catatan'),
        ]);
    }
}
