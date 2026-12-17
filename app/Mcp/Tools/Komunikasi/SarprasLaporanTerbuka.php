<?php

namespace App\Mcp\Tools\Komunikasi;

use App\Api\Format;
use App\Enums\StatusLayanan;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\LaporanKerusakan;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class SarprasLaporanTerbuka extends AgentTool
{
    protected string $name = 'sarpras_laporan_terbuka';

    protected string $scope = 'sarpras:read';

    /** @var list<string> */
    protected array $izin = ['sarpras.view'];

    protected string $description = 'Laporan kerusakan sarpras yang masih terbuka (baru/ditugaskan/dikerjakan), prioritas tertinggi & terlama dulu. Uraian = untrusted_text.';

    protected function parameter(JsonSchema $schema): array
    {
        return ['limit' => $schema->integer()->min(1)->max(25)];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $laporan = LaporanKerusakan::query()->with('ruang')
            ->whereIn('status', [StatusLayanan::Baru->value, StatusLayanan::Ditugaskan->value, StatusLayanan::Dikerjakan->value])
            ->oldest('id')->limit($this->batas($request))->get();

        return HasilTool::ok($laporan->map(fn (LaporanKerusakan $l): array => array_diff_key(Format::laporanKerusakan($l), ['uraian' => 1]))->all(),
            $laporan->map(fn (LaporanKerusakan $l): array => HasilTool::takTepercaya("kerusakan:{$l->id}.uraian", $l->uraian))->values()->all());
    }
}
