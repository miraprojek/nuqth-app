<?php

namespace App\Mcp\Tools\Keuangan;

use App\Actions\Keuangan\TerbitkanTagihanMassal;
use App\Agent\ActionRunner;
use App\Agent\ResultStatus;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class TagihanDrafMassal extends AgentTool
{
    protected string $name = 'tagihan_draf_massal';

    protected string $scope = 'tagihan:draft';

    protected string $description = 'PRATINJAU tagihan massal tanpa menyimpan (selalu dry-run): jumlah tagihan, total rupiah, yang dilewati. Untuk menerbitkan gunakan tagihan_terbitkan (R2).';

    protected function parameter(JsonSchema $schema): array
    {
        return TagihanTerbitkan::skema($schema);
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $hasil = app(ActionRunner::class)->run(app(TerbitkanTagihanMassal::class), $konteks->actor, TagihanTerbitkan::input($request), dryRun: true);

        if ($hasil->status !== ResultStatus::Ok) {
            return HasilTool::dariAction($hasil);
        }

        $d = is_array($hasil->data) ? $hasil->data : [];

        return new HasilTool('ok', ['jumlah_tagihan' => (int) ($d['jumlah'] ?? 0), 'total' => (int) ($d['total'] ?? 0), 'dilewati' => (int) ($d['dilewati'] ?? 0)],
            warnings: $hasil->warnings, nextSteps: ['Bila sesuai, ajukan dengan tagihan_terbitkan (masuk Antrean Persetujuan).'], pesan: $hasil->message, dryRun: true);
    }
}
