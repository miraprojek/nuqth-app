<?php

namespace App\Mcp\Tools\Santri;

use App\Enums\StatusDokumenSpmb;
use App\Mcp\AgentKonteks;
use App\Mcp\AgentTool;
use App\Mcp\HasilTool;
use App\Models\SpmbPendaftar;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;

final class SpmbCekKelengkapan extends AgentTool
{
    protected string $name = 'spmb_cek_kelengkapan';

    protected string $scope = 'spmb:read';

    /** @var list<string> */
    protected array $izin = ['spmb.view'];

    protected string $description = 'Periksa kelengkapan berkas wajib seorang pendaftar menurut jalurnya: ada/tidak, status sah/menunggu/perbaiki.';

    protected function parameter(JsonSchema $schema): array
    {
        return ['spmb_pendaftar_id' => $schema->integer()->required()];
    }

    protected function run(Request $request, AgentKonteks $konteks): HasilTool
    {
        $p = SpmbPendaftar::query()->with(['jalur', 'dokumen'])->findOrFail((int) $request->get('spmb_pendaftar_id'));
        $wajib = $p->jalur->dokumen();
        $ada = $p->dokumenTerkini();
        $rincian = [];

        foreach ($wajib as $jenis => $label) {
            $d = $ada[$jenis] ?? null;
            $status = $d?->status;
            $rincian[] = ['jenis' => $jenis, 'label' => $label, 'ada' => $d !== null,
                'status' => $status instanceof StatusDokumenSpmb ? $status->value : $status];
        }

        $kurang = array_values(array_filter($rincian, fn (array $r): bool => ! $r['ada'] || $r['status'] !== StatusDokumenSpmb::Sah->value));

        return HasilTool::ok(['pendaftar' => ['id' => $p->id, 'nomor' => $p->nomor, 'nama' => $p->nama, 'status' => $p->status->value],
            'lengkap' => $kurang === [], 'berkas' => $rincian, 'kurang' => array_column($kurang, 'label')],
            nextSteps: $kurang === [] ? ['Berkas lengkap; verifikasi dapat diajukan lewat spmb_set_status.'] : ['Minta pendaftar melengkapi berkas yang kurang.']);
    }
}
