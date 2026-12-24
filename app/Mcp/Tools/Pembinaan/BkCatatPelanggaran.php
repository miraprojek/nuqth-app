<?php

namespace App\Mcp\Tools\Pembinaan;

use App\Actions\Bk\CatatPelanggaran;
use App\Agent\ActionRunner;
use App\Agent\Risk;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

/** R1, naik ke R2 bila poinnya melewati ambang: tindakan disiplin dan surat panggilan bernomor akan terbit otomatis (D-236). */
final class BkCatatPelanggaran extends AgentTool
{
    protected string $name = 'bk_catat_pelanggaran';

    protected string $scope = 'bk:write';

    protected Risk $risk = Risk::R1;

    protected string $description = 'SENSITIF (diaudit). Catat pelanggaran santri; poin mengikuti kategori. Bila melewati ambang disiplin, otomatis menjadi R2 → menunggu persetujuan karena surat panggilan akan terbit.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'santri_id' => $schema->integer()->required(),
            'pelanggaran_kategori_id' => $schema->integer()->required(),
            'waktu' => $schema->string()->format('date-time'),
            'uraian' => $schema->string()->max(1000),
            'lokasi' => $schema->string()->max(150),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $input = $this->ambil($request, ['santri_id', 'pelanggaran_kategori_id', 'waktu', 'uraian', 'lokasi']);
        $uji = app(ActionRunner::class)->run(app(CatatPelanggaran::class), $konteks->actor, $input, dryRun: true);
        $konteks->ringkasan = 'Catat pelanggaran yang melewati ambang disiplin';

        return $this->jalankan($request, CatatPelanggaran::class, $input, ($uji->data['tindakan_ids'] ?? []) === [] ? null : Risk::R2);
    }
}
