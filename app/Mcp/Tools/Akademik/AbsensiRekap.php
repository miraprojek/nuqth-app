<?php

namespace App\Mcp\Tools\Akademik;

use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\Kelas;
use App\Queries\RekapKehadiran;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;

final class AbsensiRekap extends AgentTool
{
    protected string $name = 'absensi_rekap';

    protected string $scope = 'akademik:read';

    /** @var list<string> */
    protected array $izin = ['absensi.view'];

    protected string $description = 'Rekap kehadiran harian per kelas dalam rentang (bawaan 30 hari, maks 62). Hari efektif tanpa catatan = "belum tercatat", tidak dianggap alpa.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'kelas_id' => $schema->integer(),
            'unit_id' => $schema->integer(),
            'mulai' => $schema->string()->format('date'),
            'selesai' => $schema->string()->format('date'),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $selesai = $request->get('selesai') ? CarbonImmutable::parse((string) $request->get('selesai')) : CarbonImmutable::today();
        $mulai = $request->get('mulai') ? CarbonImmutable::parse((string) $request->get('mulai')) : $selesai->subDays(29);

        if ($mulai->greaterThan($selesai) || $mulai->diffInDays($selesai) > 61) {
            throw ValidationException::withMessages(['mulai' => 'Rentang tanggal harus 1–62 hari.']);
        }

        $kelas = Kelas::query()->whereHas('tahunAjaran', fn ($q) => $q->where('is_aktif', true))
            ->when($request->get('kelas_id'), fn ($q, $id) => $q->whereKey((int) $id))
            ->when($request->get('unit_id'), fn ($q, $id) => $q->where('unit_id', (int) $id))
            ->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();

        return HasilTool::ok(['mulai' => $mulai->toDateString(), 'selesai' => $selesai->toDateString(),
            'kelas' => $kelas === [] ? [] : app(RekapKehadiran::class)->perKelas($kelas, $mulai, $selesai)]);
    }
}
