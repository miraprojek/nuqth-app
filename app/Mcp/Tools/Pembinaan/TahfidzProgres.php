<?php

namespace App\Mcp\Tools\Pembinaan;

use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Mcp\Tools\Santri\SantriTerjangkau;
use App\Queries\Pembinaan\ProgresTahfidz;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class TahfidzProgres extends AgentTool
{
    protected string $name = 'tahfidz_progres';

    protected string $scope = 'tahfidz:read';

    /** @var list<string> */
    protected array $izin = ['tahfidz.view'];

    protected string $description = 'Progres hafalan per santri (satu santri atau satu kelas): ayat & juz hafal, persen terhadap target, status ok/warn/danger/netral, setoran terakhir.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'santri_id' => $schema->integer(),
            'kelas_id' => $schema->integer(),
            'limit' => $schema->integer()->min(1)->max(50),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        if ($request->get('santri_id') === null && $request->get('kelas_id') === null) {
            return HasilTool::galat('validasi', 'Isi santri_id atau kelas_id.');
        }

        $santri = SantriTerjangkau::kueri($konteks)->with('kelas')->where('status', 'aktif')
            ->when($request->get('santri_id'), fn ($q, $id) => $q->whereKey((int) $id))
            ->when($request->get('kelas_id'), fn ($q, $id) => $q->where('kelas_id', (int) $id))
            ->orderBy('nama')->limit($this->batas($request, 30, 50))->get();

        $data = array_map(fn (array $r): array => array_diff_key($r, ['per_juz' => 1]), array_values(app(ProgresTahfidz::class)->daftar($santri)));

        return HasilTool::ok($data);
    }
}
