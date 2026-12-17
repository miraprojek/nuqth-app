<?php

namespace App\Mcp\Tools\Akademik;

use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\Kelas;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;

final class RaporStatusKesiapan extends AgentTool
{
    protected string $name = 'rapor_status_kesiapan';

    protected string $scope = 'akademik:read';

    /** @var list<string> */
    protected array $izin = ['nilai.view', 'rapor.view'];

    protected string $description = 'Kesiapan rapor semester aktif per kelas: penilaian final vs total mapel, rapor draft/final/terbit, dan apa yang masih kurang.';

    protected function parameter(JsonSchema $schema): array
    {
        return ['kelas_id' => $schema->integer()->description('Kosong = semua kelas aktif dalam cakupan.')];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $kelas = Kelas::query()->with('tahunAjaran')->whereHas('tahunAjaran', fn ($q) => $q->where('is_aktif', true))
            ->when($request->get('kelas_id'), fn ($q, $id) => $q->whereKey((int) $id))->orderBy('nama')->limit(60)->get();

        $data = $kelas->map(function (Kelas $k): array {
            $ta = $k->tahunAjaran;
            $sem = $ta->semester_aktif->value;
            $mk = DB::table('mapel_kelas')->where('kelas_id', $k->id)->pluck('id');
            $final = DB::table('penilaian')->whereIn('mapel_kelas_id', $mk)->where('tahun_ajaran_id', $ta->id)->where('semester', $sem)->where('status', 'final')->count();
            $rapor = DB::table('rapor')->whereNull('deleted_at')->where('kelas_id', $k->id)->where('tahun_ajaran_id', $ta->id)->where('semester', $sem)
                ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

            return ['kelas_id' => $k->id, 'kelas' => $k->nama, 'mapel' => $mk->count(), 'penilaian_final' => $final,
                'rapor' => ['draft' => (int) ($rapor['draft'] ?? 0), 'final' => (int) ($rapor['final'] ?? 0), 'terbit' => (int) ($rapor['terbit'] ?? 0)],
                'siap' => $mk->count() > 0 && $final === $mk->count()];
        })->all();

        return HasilTool::ok($data);
    }
}
