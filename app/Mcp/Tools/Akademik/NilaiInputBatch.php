<?php

namespace App\Mcp\Tools\Akademik;

use App\Actions\Akademik\Nilai\SimpanNilai;
use App\Agent\Risk;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class NilaiInputBatch extends AgentTool
{
    protected string $name = 'nilai_input_batch';

    protected string $scope = 'nilai:write';

    protected Risk $risk = Risk::R1;

    protected string $description = 'Input nilai banyak santri untuk satu mapel-kelas & semester (angka 0–100). Penilaian yang sudah final/terkunci ditolak. Maks 200 entri.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'mapel_kelas_id' => $schema->integer()->required(),
            'semester' => $schema->integer()->enum([1, 2])->required()->description('1 = ganjil, 2 = genap.'),
            'entri' => $schema->array()->max(200)->required()->items($schema->object([
                'santri_id' => $schema->integer()->required(),
                'komponen_nilai_id' => $schema->integer()->required(),
                'angka' => $schema->number()->required(),
                'deskripsi' => $schema->string()->max(500),
            ])),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $entri = array_map(fn (mixed $e): array => array_intersect_key((array) $e, array_flip(['santri_id', 'komponen_nilai_id', 'angka', 'deskripsi'])) + ['angka' => null],
            (array) $request->get('entri', []));

        return $this->jalankan($request, SimpanNilai::class,
            ['mapel_kelas_id' => $request->get('mapel_kelas_id'), 'semester' => $request->get('semester'), 'entri' => $entri]);
    }
}
