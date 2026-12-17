<?php

namespace App\Mcp\Tools\Keuangan;

use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Queries\Keuangan\UmurPiutang;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class TagihanTunggakan extends AgentTool
{
    protected string $name = 'tagihan_tunggakan';

    protected string $scope = 'keuangan:read';

    /** @var list<string> */
    protected array $izin = ['tagihan.view'];

    protected string $description = 'Umur piutang santri (rupiah bulat): total per kelompok umur dan santri dengan tunggakan terbesar/terlama.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'unit_id' => $schema->integer(),
            'per_tanggal' => $schema->string()->format('date'),
            'limit' => $schema->integer()->min(1)->max(50),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $tanggal = $request->get('per_tanggal') ? (string) $request->get('per_tanggal') : null;
        $kelompok = array_fill_keys(array_keys(UmurPiutang::KELOMPOK), 0);
        $total = 0;
        $jumlah = 0;
        $santri = [];

        foreach (CakupanUnitKeuangan::unit($konteks, $request->get('unit_id')) as $unit) {
            $h = UmurPiutang::hitung($tanggal, $unit);

            foreach ($h['kelompok'] as $k => $v) {
                $kelompok[$k] += $v;
            }

            $total += $h['total'];
            $jumlah += $h['jumlah_tagihan'];
            $santri = [...$santri, ...$h['santri']];
        }

        usort($santri, fn (array $a, array $b): int => [$b['total'], $b['terlama']] <=> [$a['total'], $a['terlama']]);

        return HasilTool::ok(['per_tanggal' => $tanggal ?? today()->toDateString(), 'total' => $total, 'jumlah_tagihan' => $jumlah,
            'kelompok' => $kelompok, 'santri' => array_slice($santri, 0, $this->batas($request, 20, 50))],
            nextSteps: ['Pengingat ke wali dikirim lewat pengumuman_draf → pengumuman_terbitkan (R2, perlu persetujuan).']);
    }
}
