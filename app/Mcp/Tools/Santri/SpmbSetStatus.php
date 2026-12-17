<?php

namespace App\Mcp\Tools\Santri;

use App\Actions\Spmb\TetapkanKelulusanSpmb;
use App\Actions\Spmb\VerifikasiPendaftar;
use App\Agent\Risk;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\SpmbPendaftar;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class SpmbSetStatus extends AgentTool
{
    protected string $name = 'spmb_set_status';

    protected string $scope = 'spmb:decide';

    protected Risk $risk = Risk::R2;

    protected string $description = 'AJUKAN keputusan pendaftar: verifikasi berkas (terverifikasi/perbaikan/batal) atau hasil seleksi (diterima/cadangan/ditolak). Selalu R2 → Antrean Persetujuan Agent.';

    protected function parameter(JsonSchema $schema): array
    {
        return [
            'spmb_pendaftar_id' => $schema->integer()->required(),
            'status' => $schema->string()->enum(['terverifikasi', 'perbaikan', 'batal', 'diterima', 'cadangan', 'ditolak'])->required(),
            'catatan' => $schema->string()->max(1000)->description('Wajib bila status perbaikan.'),
        ];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $p = SpmbPendaftar::query()->findOrFail((int) $request->get('spmb_pendaftar_id'));
        $status = (string) $request->get('status');
        $konteks->ringkasan = "Tetapkan pendaftar {$p->nama} ({$p->nomor}) menjadi {$status}";

        if (in_array($status, ['diterima', 'cadangan', 'ditolak'], true)) {
            return $this->jalankan($request, TetapkanKelulusanSpmb::class, ['spmb_pendaftar_ids' => [$p->id], 'hasil' => $status], Risk::R2);
        }

        return $this->jalankan($request, VerifikasiPendaftar::class,
            ['spmb_pendaftar_id' => $p->id, 'keputusan' => $status, 'catatan' => $request->get('catatan')], Risk::R2);
    }
}
