<?php

namespace App\Mcp\Tools\Pembinaan;

use App\Actions\Tahfidz\CatatSetoranHafalan;
use App\Agent\Risk;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class TahfidzCatatSetoran extends AgentTool
{
    protected string $name = 'tahfidz_catat_setoran';

    protected string $scope = 'tahfidz:write';

    protected Risk $risk = Risk::R1;

    protected string $description = 'Catat setoran hafalan (ziyadah/murajaah/tasmi) satu/banyak santri dengan penguji = penanggung jawab token. Rentang surah:ayat + nilai kelancaran & tajwid 0–100. Dapat diurungkan 24 jam (agent_undo).';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'tanggal' => $schema->string()->format('date')->required(),
            'jenis' => $schema->string()->enum(['ziyadah', 'murajaah', 'tasmi'])->required(),
            'halaqah_id' => $schema->integer(),
            'entri' => $schema->array()->max(200)->required()->items($schema->object([
                'santri_id' => $schema->integer()->required(),
                'surah_awal' => $schema->integer()->required(), 'ayat_awal' => $schema->integer()->required(),
                'surah_akhir' => $schema->integer()->required(), 'ayat_akhir' => $schema->integer()->required(),
                'nilai_kelancaran' => $schema->integer()->required(), 'nilai_tajwid' => $schema->integer()->required(),
                'catatan' => $schema->string()->max(500),
            ])),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $kolom = ['santri_id', 'surah_awal', 'ayat_awal', 'surah_akhir', 'ayat_akhir', 'nilai_kelancaran', 'nilai_tajwid', 'halaman', 'catatan'];
        $entri = array_map(fn (mixed $e): array => array_intersect_key((array) $e, array_flip($kolom)), (array) $request->get('entri', []));

        return $this->jalankan($request, CatatSetoranHafalan::class, [
            'tanggal' => $request->get('tanggal'), 'jenis' => $request->get('jenis'), 'halaqah_id' => $request->get('halaqah_id'), 'entri' => $entri,
        ]);
    }
}
