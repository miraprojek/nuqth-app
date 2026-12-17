<?php

namespace App\Mcp\Tools\Keuangan;

use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Queries\Keuangan\FilterLaporan;
use App\Queries\Keuangan\LaporanKeuangan as Laporan;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class LaporanKeuangan extends AgentTool
{
    protected string $name = 'laporan_keuangan';

    protected string $scope = 'laporan:read';

    /** @var list<string> */
    protected array $izin = ['keuangan.laporan'];

    protected string $description = 'Laporan keuangan ISAK 35 (rupiah bulat): posisi keuangan atau penghasilan komprehensif, periode dari–sampai, opsional unit & dana.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'jenis' => $schema->string()->enum(['posisi', 'penghasilan'])->required(),
            'dari' => $schema->string()->format('date'),
            'sampai' => $schema->string()->format('date'),
            'unit_id' => $schema->integer(),
            'dana' => $schema->string()->enum(['tanpa_pembatasan', 'dengan_pembatasan']),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $unit = CakupanUnitKeuangan::unit($konteks, $request->get('unit_id'));

        if (count($unit) > 1) {
            return HasilTool::galat('validasi', 'Token ini dibatasi beberapa unit; isi unit_id.');
        }

        $filter = FilterLaporan::dari(['dari' => $request->get('dari'), 'sampai' => $request->get('sampai'), 'unit_id' => $unit[0], 'dana' => $request->get('dana')]);
        $lap = Laporan::untuk($filter);

        return HasilTool::ok(['filter' => $filter->toArray(),
            'laporan' => $request->get('jenis') === 'posisi' ? $lap->posisiKeuangan() : $lap->penghasilanKomprehensif()]);
    }
}
