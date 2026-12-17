<?php

namespace App\Mcp\Tools\Akademik;

use App\Actions\Absensi\CatatAbsensiHarian;
use App\Agent\Risk;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class AbsensiCatatHarian extends AgentTool
{
    protected string $name = 'absensi_catat_harian';

    protected string $scope = 'absensi:write';

    protected Risk $risk = Risk::R1;

    protected string $description = 'Catat absensi harian satu kelas (hari ini, hari efektif). Entri: santri_id + status hadir/sakit/izin/alpa/dispensasi. Maks 200 entri. Pakai dry_run dulu.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'kelas_id' => $schema->integer()->required(),
            'tanggal' => $schema->string()->format('date')->required(),
            'entri' => $schema->array()->max(200)->required()->items($schema->object([
                'santri_id' => $schema->integer()->required(),
                'status' => $schema->string()->enum(['hadir', 'sakit', 'izin', 'alpa', 'dispensasi'])->required(),
                'keterangan' => $schema->string()->max(255),
            ])),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $entri = array_map(fn (mixed $e): array => array_intersect_key((array) $e, array_flip(['santri_id', 'status', 'keterangan'])) + ['metode' => 'manual'],
            (array) $request->get('entri', []));

        return $this->jalankan($request, CatatAbsensiHarian::class,
            ['kelas_id' => $request->get('kelas_id'), 'tanggal' => $request->get('tanggal'), 'entri' => $entri]);
    }
}
