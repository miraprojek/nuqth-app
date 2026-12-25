<?php

namespace App\Mcp\Tools\Pembinaan;

use App\Api\Format;
use App\Enums\Semester;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\Kelas;
use App\Models\LaporanKepribadian;
use App\Support\Akademik\AnggotaRombel;
use App\Support\Potensi\AksesPotensi;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

/** Hanya jumlah per rombel. `AksesKepribadian` menolak agent, jadi nama santri dan isi laporan tidak dibaca di sini (D-202). */
final class KepribadianStatus extends AgentTool
{
    protected string $name = 'kepribadian_status';

    protected string $scope = 'kepribadian:read';

    /** @var list<string> */
    protected array $izin = ['kepribadian.view'];

    protected string $description = 'SENSITIF (diaudit). Kemajuan Laporan Kepribadian per rombel pada tahun ajaran aktif: jumlah santri, belum dibuat, draf, dan terbit. Tanpa nama dan isi laporan.';

    protected function parameter(JsonSchema $schema): array
    {
        return ['unit_id' => $schema->integer(), 'semester' => $schema->integer()->min(1)->max(2)];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $actor = $konteks->actor;
        $kelas = Kelas::query()->with('tahunAjaran')->whereHas('tahunAjaran', fn ($q) => $q->where('is_aktif', true))->when($request->get('unit_id'), fn ($q, $id) => $q->where('unit_id', (int) $id))
            ->when(! $actor->can('kepribadian.semua'), fn ($q) => $q->whereIn('id', AksesPotensi::kelasWali($actor)))->orderBy('unit_id')->orderBy('tingkat')->orderBy('nama')->limit(100)->get();
        $santri = AnggotaRombel::jumlah(array_values($kelas->pluck('id')->all()));
        $laporan = LaporanKepribadian::query()->toBase()->whereIn('kelas_id', $kelas->pluck('id'))->groupBy('kelas_id', 'semester', 'status')->selectRaw('kelas_id, semester, status, count(*) as n')->get();

        return HasilTool::ok($kelas->map(function (Kelas $k) use ($request, $santri, $laporan): array {
            $semester = Semester::tryFrom((int) $request->get('semester')) ?? $k->tahunAjaran->semester_aktif;
            $n = $laporan->where('kelas_id', $k->id)->where('semester', $semester->value)->pluck('n', 'status');
            [$total, $draf, $terbit] = [(int) ($santri[$k->id] ?? 0), (int) ($n['draf'] ?? 0), (int) ($n['terbit'] ?? 0)];

            return ['kelas' => Format::rujukan($k), 'semester' => $semester->value, 'santri' => $total, 'belum_dibuat' => max(0, $total - $draf - $terbit), 'draf' => $draf, 'terbit' => $terbit];
        })->all());
    }
}
