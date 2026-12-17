<?php

namespace App\Mcp\Tools\Akademik;

use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\Kelas;
use App\Queries\Dasbor\KelasDiabsen;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class AbsensiKelasBelumDiabsen extends AgentTool
{
    protected string $name = 'absensi_kelas_belum_diabsen';

    protected string $scope = 'akademik:read';

    /** @var list<string> */
    protected array $izin = ['absensi.view', 'absensi.catat_harian'];

    protected string $description = 'Kelas wajib absen harian (hari efektif) yang belum/sudah diabsen pada tanggal tertentu (bawaan hari ini).';

    protected function parameter(JsonSchema $schema): array
    {
        return ['tanggal' => $schema->string()->format('date')];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $tanggal = CarbonImmutable::parse((string) ($request->get('tanggal') ?: today()->toDateString()));
        $r = app(KelasDiabsen::class)->pada($tanggal);
        $fmt = fn (Kelas $k): array => ['id' => $k->id, 'nama' => $k->nama, 'unit_id' => $k->unit_id];

        return HasilTool::ok(['tanggal' => $tanggal->toDateString(), 'wajib' => $r['wajib']->count(), 'sudah' => $r['sudah']->count(),
            'belum' => $r['belum']->map($fmt)->values()->all()]);
    }
}
