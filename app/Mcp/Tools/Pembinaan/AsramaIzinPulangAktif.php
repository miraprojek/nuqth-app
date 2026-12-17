<?php

namespace App\Mcp\Tools\Pembinaan;

use App\Api\Format;
use App\Enums\StatusIzinSantri;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\IzinSantri;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class AsramaIzinPulangAktif extends AgentTool
{
    protected string $name = 'asrama_izin_pulang_aktif';

    protected string $scope = 'asrama:read';

    /** @var list<string> */
    protected array $izin = ['izin_santri.view', 'asrama.view'];

    protected string $description = 'Santri yang sedang di luar pondok (izin keluar/pulang/sakit berstatus keluar), termasuk yang terlambat kembali.';

    protected function parameter(JsonSchema $schema): array
    {
        return ['limit' => $schema->integer()->min(1)->max(50)];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $izin = IzinSantri::query()->with('santri')->where('status', StatusIzinSantri::Keluar->value)
            ->orderBy('rencana_kembali')->limit($this->batas($request, 25, 50))->get();

        $data = $izin->map(fn (IzinSantri $i): array => array_diff_key(Format::izinSantri($i), ['keperluan' => 1, 'tujuan' => 1])
            + ['terlambat' => $i->rencana_kembali->isPast()])->all();

        return HasilTool::ok($data, warnings: collect($data)->where('terlambat', true)->isEmpty() ? [] : ['Ada santri yang melewati rencana kembali.']);
    }
}
