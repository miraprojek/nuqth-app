<?php

namespace App\Mcp\Tools\Komunikasi;

use App\Actions\Komunikasi\Bantuan\BalasTiket;
use App\Agent\Risk;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class TiketJawab extends AgentTool
{
    protected string $name = 'tiket_jawab';

    protected string $scope = 'tiket:answer';

    protected Risk $risk = Risk::R1;

    protected string $description = 'Balas tiket bantuan atas nama penanggung jawab token. Wajib yakin=true (jawaban berdasar KB/data, bukan tebakan); bila ragu kirim internal=true sebagai catatan untuk petugas.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'tiket_id' => $schema->integer()->required(),
            'isi' => $schema->string()->max(5000)->required(),
            'yakin' => $schema->boolean()->required()->description('true hanya bila jawaban bersumber dari KB/data pondok.'),
            'internal' => $schema->boolean()->description('true = catatan internal, tidak terlihat pelapor.'),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $internal = (bool) $request->get('internal', false);

        if (! $internal && $request->get('yakin') !== true) {
            return HasilTool::ditolak('tidak_yakin', 'Balasan ke pelapor butuh yakin=true. Bila ragu, kirim sebagai internal=true agar ditinjau petugas.');
        }

        return $this->jalankan($request, BalasTiket::class, ['tiket_id' => $request->get('tiket_id'), 'isi' => $request->get('isi'), 'internal' => $internal]);
    }
}
