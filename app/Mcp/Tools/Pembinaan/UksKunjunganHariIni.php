<?php

namespace App\Mcp\Tools\Pembinaan;

use App\Api\Format;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\UksKunjungan;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class UksKunjunganHariIni extends AgentTool
{
    protected string $name = 'uks_kunjungan_hari_ini';

    protected string $scope = 'uks:read';

    /** @var list<string> */
    protected array $izin = ['uks.view'];

    protected string $description = 'SENSITIF (diaudit). Kunjungan UKS hari ini: waktu, santri, prioritas, kondisi pulang, rujukan. Keluhan/tindakan/obat tidak pernah dikirim.';

    protected function parameter(JsonSchema $schema): array
    {
        return [];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $data = UksKunjungan::query()->with('santri')->whereDate('waktu_datang', today())->orderBy('waktu_datang')->limit(100)->get()
            ->map(fn (UksKunjungan $k): array => array_diff_key(Format::kunjunganUks($k), ['keluhan' => 1]))->all();

        return HasilTool::ok(['tanggal' => today()->toDateString(), 'jumlah' => count($data), 'kunjungan' => $data,
            'masih_dirawat' => count(array_filter($data, fn (array $k): bool => $k['waktu_selesai'] === null))]);
    }
}
